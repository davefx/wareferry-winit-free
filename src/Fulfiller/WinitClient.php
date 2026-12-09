<?php
/**
 * WINIT fulfilment API client.
 *
 * @package Wareferry\Winit
 */

namespace Wareferry\Winit\Fulfiller;

use DateTimeImmutable;
use DateTimeZone;
use Wareferry\Winit\Core\Fulfilment\ApiException;
use Wareferry\Winit\Core\Fulfilment\CancelsOrdersInterface;
use Wareferry\Winit\Core\Fulfilment\Dto\ApiError;
use Wareferry\Winit\Core\Fulfilment\Dto\OrderLine;
use Wareferry\Winit\Core\Fulfilment\Dto\OrderStatus;
use Wareferry\Winit\Core\Fulfilment\Dto\OutboundOrderRequest;
use Wareferry\Winit\Core\Fulfilment\Dto\TrackingEvent;
use Wareferry\Winit\Core\Fulfilment\Dto\CostEstimate;
use Wareferry\Winit\Core\Fulfilment\Dto\ShippedBatch;
use Wareferry\Winit\Core\Fulfilment\Dto\StockBatch;
use Wareferry\Winit\Core\Fulfilment\Dto\Warehouse;
use Wareferry\Winit\Core\Fulfilment\FulfilmentClientInterface;
use Wareferry\Winit\Core\Fulfilment\ListsServicesInterface;
use Wareferry\Winit\Core\Fulfilment\EstimatesCostInterface;
use Wareferry\Winit\Core\Fulfilment\ListsWarehousesInterface;
use Wareferry\Winit\Core\Fulfilment\ReportsBatchStockInterface;
use Wareferry\Winit\Core\Fulfilment\ReportsShippedBatchesInterface;
use Wareferry\Winit\Core\Fulfilment\TrackingStatusMap;
use Wareferry\Winit\Fulfiller\Api\Endpoints;
use Wareferry\Winit\Fulfiller\Api\WinitTransport;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are plain text; every place that shows one escapes it there.

/**
 * Talks to WINIT's overseas-warehouse outbound APIs (docs/WINIT-API-SPEC.md §5).
 *
 * This class only maps between the plugin DTOs and WINIT's payloads; signing and HTTP live in
 * WinitTransport.
 *
 * WINIT identifies an outbound order by its own number (WO…), and one shop order can become
 * several WINIT orders when WINIT splits it between warehouses. The plugin only knows its own
 * reference, sent as `shipperOrderNo`, so every call about an existing order first looks the
 * WINIT numbers up with queryOutboundOrderList, filtered by `sellerOrderNo`.
 *
 * Batch stock (ReportsBatchStockInterface) is not implemented. TODO: WINIT's batch inventory
 * query (winit.inventory.type.batch.query) documents batch filters in the request but no batch
 * or expiry field in its response. See docs/API-QUESTIONS.md.
 */
final class WinitClient implements FulfilmentClientInterface, CancelsOrdersInterface, ListsWarehousesInterface, ListsServicesInterface, ReportsBatchStockInterface, ReportsShippedBatchesInterface, EstimatesCostInterface {

	/**
	 * Longest `shipperOrderNo` WINIT accepts (String(40)).
	 */
	public const MAX_REFERENCE_LENGTH = 40;

	/**
	 * `storeType` of every order: the marketplace the order comes from.
	 */
	public const STORE_TYPE = 'WooCommerce';

	/**
	 * How far back, in days, the order lookup searches by submit date.
	 *
	 * TODO: queryOutboundOrderList requires a date range and WINIT does not document a maximum
	 * span. See docs/API-QUESTIONS.md.
	 */
	public const LOOKUP_DAYS = 90;

	/**
	 * Rows asked for in one order lookup. One reference only matches a few WINIT orders.
	 */
	private const LOOKUP_PAGE_SIZE = 50;

	/**
	 * Most order or tracking numbers the tracking query takes at once.
	 */
	private const TRACKING_BATCH = 30;

	/**
	 * WINIT error code for "the order is being voided; check again later".
	 */
	private const CODE_VOIDING = '02010250093';

	private const STATUS_VOIDED = 'VO';

	/**
	 * Status of an order WINIT is voiding.
	 */
	private const STATUS_VOIDING = 'VOI';

	/**
	 * Statuses WINIT can void (answer of 2026-12-04): draft, pending outbound confirmation,
	 * outbound confirmed and picking completed.
	 */
	private const VOIDABLE_STATUSES = array( 'DR', 'CFI', 'CF', 'PKC' );

	/**
	 * WINIT outbound order status (id/275) => order state.
	 *
	 * Draft and "confirming" orders are still being checked by WINIT, and so is an order being
	 * voided. A voided order failed: WINIT voids orders itself when it cannot fulfil them (no
	 * stock, label failure, overweight…), and the reason comes in `reasonForVoid`. Every other
	 * status means WINIT accepted the order; shipment progress is the tracking's business.
	 */
	private const ORDER_STATES = array(
		'DR'  => OrderStatus::STATE_PROCESSING,
		'CFI' => OrderStatus::STATE_PROCESSING,
		'VOI' => OrderStatus::STATE_PROCESSING,
		'CF'  => OrderStatus::STATE_ACCEPTED,
		'PKC' => OrderStatus::STATE_ACCEPTED,
		'PAC' => OrderStatus::STATE_ACCEPTED,
		'TSC' => OrderStatus::STATE_ACCEPTED,
		'OBC' => OrderStatus::STATE_ACCEPTED,
		'DLI' => OrderStatus::STATE_ACCEPTED,
		'HPO' => OrderStatus::STATE_ACCEPTED,
		'DLC' => OrderStatus::STATE_ACCEPTED,
		'DLF' => OrderStatus::STATE_ACCEPTED,
		'DSC' => OrderStatus::STATE_ACCEPTED,
		'EX'  => OrderStatus::STATE_EXCEPTION,
		'VO'  => OrderStatus::STATE_FAILED,
	);

	/**
	 * Transport.
	 *
	 * @var WinitTransport
	 */
	private WinitTransport $transport;

	/**
	 * Warehouse chosen in the settings, used to list its delivery services.
	 *
	 * @var string
	 */
	private string $warehouse_code;

	/**
	 * Tracking code map.
	 *
	 * @var TrackingStatusMap
	 */
	private TrackingStatusMap $tracking_map;

	/**
	 * Constructor.
	 *
	 * @param WinitTransport         $transport      Transport.
	 * @param string                 $warehouse_code Warehouse chosen in the settings, or empty.
	 * @param TrackingStatusMap|null $tracking_map   Tracking code map; defaults to the known WINIT codes.
	 */
	public function __construct( WinitTransport $transport, string $warehouse_code = '', ?TrackingStatusMap $tracking_map = null ) {
		$this->transport      = $transport;
		$this->warehouse_code = $warehouse_code;
		$this->tracking_map   = $tracking_map ?? TrackingCodes::map();
	}

	/**
	 * Lists the warehouses: cheap, signed with both secrets, and needs no business data.
	 *
	 * @throws ApiException When the connection or the credentials fail.
	 */
	public function test_connection(): void {
		$this->warehouse_rows();
	}

	/**
	 * Every warehouse the seller can use.
	 *
	 * WINIT returns a free-text address but no country code, and advises inferring the country
	 * from the warehouse name (2026-12-04, e.g. "USWC"). See warehouse_country().
	 *
	 * @return Warehouse[]
	 * @throws ApiException When the call fails.
	 */
	public function list_warehouses(): array {
		$warehouses = array();

		foreach ( $this->warehouse_rows() as $row ) {
			$code         = self::text( $row, 'warehouseCode' );
			$name         = self::text( $row, 'warehouseName' );
			$warehouses[] = new Warehouse( $code, '' !== $name ? $name : $code, self::warehouse_country( $code ) );
		}

		return $warehouses;
	}

	/**
	 * Delivery methods, winitProductCode => name, of the warehouse chosen in the settings.
	 * queryDeliveryWay is per warehouse and takes WINIT's numeric warehouse ID, which
	 * queryWarehouse provides.
	 *
	 * Empty, without calling WINIT, until a warehouse is chosen: asking every warehouse takes
	 * one call each (28 in the sandbox, about two minutes), longer than a settings page load.
	 *
	 * @return array<string, string>
	 * @throws ApiException When a call fails.
	 */
	public function list_services(): array {
		if ( '' === $this->warehouse_code ) {
			return array();
		}

		$selected = array_filter(
			$this->warehouse_rows(),
			function ( array $row ): bool {
				return self::text( $row, 'warehouseCode' ) === $this->warehouse_code;
			}
		);
		$services = array();

		foreach ( $selected as $row ) {
			$id = self::text( $row, 'warehouseID' );

			if ( '' === $id ) {
				continue;
			}

			$data = $this->transport->call( Endpoints::ACTION_DELIVERY_WAYS, array( 'warehouseID' => $id ) );

			foreach ( self::rows( $data ) as $way ) {
				$code = self::text( $way, 'winitProductCode' );

				if ( '' !== $code ) {
					$name              = self::text( $way, 'deliveryWay' );
					$services[ $code ] = '' !== $name ? $name : $code;
				}
			}
		}

		return $services;
	}

	/**
	 * Batches an order was shipped from, from each WINIT order's packages
	 * (packageList[].merchandiseList[].batchList[]).
	 *
	 * Only ACTUAL batch rows count; ESTIMATE rows are WINIT's forecast before picking, so an
	 * order with only estimates returns nothing yet and the caller retries later. Voided
	 * orders are skipped. packingBatchNo is the batch; no expiry is derived, because what
	 * batchDate holds is undocumented (docs/API-QUESTIONS.md).
	 *
	 * @param string $reference      Merchant order reference (sellerOrderNo).
	 * @param string $warehouse_code Unused: WINIT finds orders by reference.
	 * @return ShippedBatch[]
	 * @throws ApiException When a call fails.
	 */
	public function shipped_batches( string $reference, string $warehouse_code ): array {
		$batches = array();

		foreach ( $this->find_orders( $reference ) as $number => $status ) {
			if ( self::STATUS_VOIDED === $status ) {
				continue;
			}

			$detail = $this->order_detail( (string) $number );

			foreach ( self::rows( $detail['packageList'] ?? null ) as $package ) {
				foreach ( self::rows( $package['merchandiseList'] ?? null ) as $merchandise ) {
					foreach ( self::rows( $merchandise['batchList'] ?? null ) as $batch ) {
						if ( 'ACTUAL' !== strtoupper( self::text( $batch, 'dataType' ) ) ) {
							continue;
						}

						$batches[] = new ShippedBatch(
							self::text( $merchandise, 'productCode' ),
							self::text( $batch, 'packingBatchNo' ),
							null,
							'',
							(int) ( $batch['dispatchQty'] ?? 0 )
						);
					}
				}
			}
		}

		return $batches;
	}

	/**
	 * Delivery cost estimate (wh.outbound.calcDeliveryFee, id/96): the order's warehouse,
	 * delivery method, destination and SKUs. WINIT answers one option per delivery method;
	 * the order's method is used, else the first.
	 *
	 * The total is `totalFeeUSD`, which despite its name is in the currency `ISOCode` gives
	 * (the docs say so). Charges come from FeeList (feeName, feeNumber, ISOCode). WINIT
	 * reports no tax apart, so net = total and tax = 0.
	 *
	 * @param OutboundOrderRequest $request The order.
	 * @throws ApiException When the call fails or WINIT returns no option.
	 */
	public function estimate_cost( OutboundOrderRequest $request ): CostEstimate {
		$recipient = $request->get_recipient();
		$products  = array();

		foreach ( $request->get_lines() as $line ) {
			$products[] = array(
				'productCode' => $line->get_sku(),
				'productNum'  => $line->get_quantity(),
			);
		}

		$data = array_filter(
			array(
				'warehouseCode'    => $request->get_warehouse_code(),
				'winitProductCode' => $request->get_service_code(),
				'country'          => strtoupper( $recipient->get_country() ),
				'region'           => $recipient->get_state(),
				'city'             => $recipient->get_city(),
				'zipCode'          => $recipient->get_postcode(),
				'productList'      => $products,
			),
			static function ( $value ): bool {
				return '' !== $value && array() !== $value;
			}
		);

		$options = self::rows( $this->transport->call( Endpoints::ACTION_ESTIMATE_FEE, $data ) );
		$chosen  = null;

		foreach ( $options as $option ) {
			if ( self::text( $option, 'deliveryWayCode' ) === $request->get_service_code() ) {
				$chosen = $option;
				break;
			}
		}

		$chosen = $chosen ?? ( $options[0] ?? null );

		if ( null === $chosen ) {
			throw new ApiException( new ApiError( ApiError::CODE_NOT_FOUND, 'WINIT returned no delivery cost for this order.' ) );
		}

		$currency = self::text( $chosen, 'ISOCode' );
		$charges  = array();

		foreach ( self::rows( $chosen['FeeList'] ?? null ) as $fee ) {
			$charges[] = array(
				'name'     => self::text( $fee, 'feeName' ),
				'amount'   => (float) ( $fee['feeNumber'] ?? 0 ),
				'currency' => '' !== self::text( $fee, 'ISOCode' ) ? self::text( $fee, 'ISOCode' ) : $currency,
			);
		}

		$total = (float) ( $chosen['totalFeeUSD'] ?? 0 );

		return new CostEstimate( $total, $total, 0.0, $currency, $charges );
	}

	/**
	 * Most SKUs per batch inventory request (documented range: 1 to 500).
	 */
	public const STOCK_SKUS_PER_QUERY = 500;

	/**
	 * Stock of the given SKUs in a warehouse, from winit.inventory.type.batch.query.
	 *
	 * Each response row becomes one StockBatch: usableQty is available, inStockQty the total,
	 * waitingOutboundQty reserved. A row with isProhibitOutbound = Y counts as unavailable.
	 *
	 * Batch fields: the documented response lists none, but the sandbox returns
	 * batchManagerType, batchDate and packingBatchNo. packingBatchNo is used as the batch
	 * number. No expiry date is derived, because what batchDate holds for each
	 * batchManagerType is not documented (docs/API-QUESTIONS.md). Without SKUs, nothing is
	 * queried: the operation requires 1 to 500 of them.
	 *
	 * @param string   $warehouse_code Warehouse code.
	 * @param string[] $skus           Merchant SKUs.
	 * @return StockBatch[]
	 * @throws ApiException When a call fails or its answer has no list of rows.
	 */
	public function list_stock_batches( string $warehouse_code, array $skus = array() ): array {
		$skus    = array_values( array_unique( array_filter( array_map( 'strval', $skus ) ) ) );
		$batches = array();

		foreach ( array_chunk( $skus, self::STOCK_SKUS_PER_QUERY ) as $chunk ) {
			$data = $this->transport->call(
				Endpoints::ACTION_BATCH_STOCK,
				array(
					'warehouseCode' => $warehouse_code,
					'merchandises'  => array_map(
						static function ( string $sku ): array {
							return array( 'merchandiseCode' => $sku );
						},
						$chunk
					),
				)
			);

			// The rows come as a list (sandbox, docs/WINIT-API-SPEC.md 5.7); an empty list means
			// no stock. Anything else is an error, never an empty warehouse, so the stock sync
			// cannot set every product to zero.
			if ( ! is_array( $data ) || ( array() !== $data && array_keys( $data ) !== range( 0, count( $data ) - 1 ) ) ) {
				throw new ApiException( new ApiError( ApiError::CODE_UNKNOWN, 'WINIT answered the stock query without its rows.' ) );
			}

			foreach ( self::rows( $data ) as $row ) {
				$batches[] = self::stock_batch( $row, $warehouse_code );
			}
		}

		return $batches;
	}

	/**
	 * Batch types whose batchDate is an expiry date, and those where it is a production date.
	 *
	 * These are registerProduct's documented batchAttributeType values (ED, EDPB, PD, PDPB;
	 * id/15); WINIT confirmed on 2026-12-02 that the batch inventory's batchManagerType uses
	 * the same codes. Any other value, or a date not in yyyyMMdd form, leaves the date unset.
	 */
	private const EXPIRY_BATCH_TYPES     = array( 'ED', 'EDPB' );
	private const PRODUCTION_BATCH_TYPES = array( 'PD', 'PDPB' );

	/**
	 * A batch date (yyyyMMdd, as in the documented example 20230101), or null.
	 *
	 * @param string $value Raw value.
	 */
	private static function batch_date( string $value ): ?DateTimeImmutable {
		if ( 1 !== preg_match( '/^(\d{4})(\d{2})(\d{2})$/', $value, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return null;
		}

		$date = DateTimeImmutable::createFromFormat( '!Ymd', $value, new DateTimeZone( 'UTC' ) );

		return false === $date ? null : $date;
	}

	/**
	 * One stock row as a StockBatch.
	 *
	 * @param array<string, mixed> $row            Response row.
	 * @param string               $warehouse_code Warehouse asked for.
	 */
	private static function stock_batch( array $row, string $warehouse_code ): StockBatch {
		$grade     = strtoupper( self::text( $row, 'merchandiseGrade' ) );
		$available = 'Y' === strtoupper( self::text( $row, 'isProhibitOutbound' ) ) ? 0 : (int) ( $row['usableQty'] ?? 0 );
		$warehouse = self::text( $row, 'warehouseCode' );
		$type      = strtoupper( self::text( $row, 'batchManagerType' ) );
		$date      = self::batch_date( self::text( $row, 'batchDate' ) );

		return new StockBatch(
			self::text( $row, 'merchandiseCode' ),
			'' !== $warehouse ? $warehouse : $warehouse_code,
			self::text( $row, 'packingBatchNo' ),
			'DEFECTIVE' === $grade ? StockBatch::QUALITY_DEFECTIVE : StockBatch::QUALITY_GOOD,
			StockBatch::SHELF_LIFE_UNKNOWN,
			in_array( $type, self::EXPIRY_BATCH_TYPES, true ) ? $date : null,
			in_array( $type, self::PRODUCTION_BATCH_TYPES, true ) ? $date : null,
			'',
			$available,
			(int) ( $row['inStockQty'] ?? 0 ),
			(int) ( $row['waitingOutboundQty'] ?? 0 )
		);
	}

	/**
	 * Creates and submits an outbound order. Never retried automatically: a lost response may
	 * hide an order WINIT did create, and get_order_status() is the safe way to find out.
	 *
	 * A duplicate `shipperOrderNo` (unique per seller account) comes back as WINIT's code
	 * 02020240140, which the transport maps to a duplicate-order validation error.
	 *
	 * @param OutboundOrderRequest $request The order.
	 * @throws ApiException When the order cannot be mapped or WINIT rejects it.
	 */
	public function create_outbound_order( OutboundOrderRequest $request ): void {
		$this->transport->call( Endpoints::ACTION_CREATE_OUTBOUND, $this->outbound_payload( $request ), false );
	}

	/**
	 * Builds the createSubmittedOrder payload (public for tests and the request log).
	 *
	 * Scalars are sent as strings, as in every WINIT example, so that the server cannot format
	 * a number differently from the signed text.
	 *
	 * @param OutboundOrderRequest $request The order.
	 * @return array<string, mixed>
	 * @throws ApiException When the order cannot be expressed in WINIT's terms.
	 */
	public function outbound_payload( OutboundOrderRequest $request ): array {
		// WINIT counts lengths in characters, not bytes (answer of 2026-12-04).
		if ( mb_strlen( $request->get_reference(), 'UTF-8' ) > self::MAX_REFERENCE_LENGTH ) {
			throw new ApiException( new ApiError( ApiError::CODE_VALIDATION, sprintf( 'WINIT accepts order references of up to %d characters.', self::MAX_REFERENCE_LENGTH ) ) );
		}

		$recipient = $request->get_recipient();
		$name      = '' !== $recipient->get_name() ? $recipient->get_name() : $recipient->get_company();

		$payload = array(
			'shipperOrderNo'       => $request->get_reference(),
			'commandType'          => 'SUBMITTED',
			// N: WINIT refuses a second order with the same number, as its docs recommend.
			'isRepeat'             => 'N',
			'warehouseCode'        => $request->get_warehouse_code(),
			'winitProductCode'     => $request->get_service_code(),
			'receiverName'         => self::clean( $name ),
			'receiverCountry'      => strtoupper( $recipient->get_country() ),
			// WINIT wants the state code (answer of 2026-12-02), which is what WooCommerce stores.
			'receiverState'        => self::clean( $recipient->get_state() ),
			'receiverCity'         => self::clean( $recipient->get_city() ),
			'receiverPostcode'     => self::clean( $recipient->get_postcode() ),
			'receiverAddressLine1' => self::clean( $recipient->get_address_1() ),
			'merchandiseList'      => self::merchandise_list( $request ),
		);

		// TODO: receiverHouseNo is mandatory for some delivery methods
		// (queryDeliveryWay.isMandoorplateNumbers) and WooCommerce has no such field. It can be
		// passed through the request's extra fields. See docs/API-QUESTIONS.md.
		$optional = array(
			'receiverAddressLine2' => $recipient->get_address_2(),
			'buyerCompany'         => '' !== $recipient->get_name() ? $recipient->get_company() : '',
			'receiverPhone'        => $recipient->get_phone(),
			'receiverEmail'        => $recipient->get_email(),
		);

		foreach ( $optional as $key => $value ) {
			$value = self::clean( $value );
			if ( '' !== $value ) {
				$payload[ $key ] = $value;
			}
		}

		$amount = self::sales_amount( $request );

		if ( null !== $amount ) {
			$payload['salesAmount'] = $amount;
			$payload['currency']    = $request->get_currency();
		}

		// WINIT added "WooCommerce" to its storeType list for this plugin (2026-12-02).
		$payload['storeType'] = self::STORE_TYPE;

		// TODO: the customer note is not sent: WINIT documents no field for a note to the
		// warehouse. See docs/API-QUESTIONS.md.
		return array_merge( $payload, $request->get_extra() );
	}

	/**
	 * State, WINIT order numbers, WINIT tracking numbers and carrier tracking numbers of every
	 * WINIT order created for the reference.
	 *
	 * @param string $reference Merchant order reference.
	 * @throws ApiException When the call fails, or WINIT has no order for the reference.
	 */
	public function get_order_status( string $reference ): OrderStatus {
		$orders = $this->find_orders( $reference );

		if ( array() === $orders ) {
			throw new ApiException( new ApiError( ApiError::CODE_NOT_FOUND, 'WINIT has no outbound order for this reference.' ) );
		}

		$states   = array();
		$waybills = array();
		$tracking = array();
		$reasons  = array();

		foreach ( array_keys( $orders ) as $number ) {
			$detail = $this->order_detail( (string) $number );
			$status = '' !== self::text( $detail, 'status' ) ? self::text( $detail, 'status' ) : $orders[ $number ];

			$states[ (string) $number ] = $status;
			$waybills[]                 = self::text( $detail, 'winitTrackingNo' );
			$tracking[]                 = self::text( $detail, 'trackingNum' );

			foreach ( self::rows( $detail['packageList'] ?? null ) as $package ) {
				foreach ( is_array( $package['trackingNos'] ?? null ) ? $package['trackingNos'] : array() as $number_in_package ) {
					$tracking[] = is_scalar( $number_in_package ) ? (string) $number_in_package : '';
				}
			}

			if ( self::STATUS_VOIDED === $status && '' !== self::text( $detail, 'reasonForVoid' ) ) {
				$reasons[] = self::text( $detail, 'reasonForVoid' );
			}
		}

		return new OrderStatus(
			$reference,
			self::aggregate_state( $states ),
			implode( ', ', array_keys( $states ) ),
			$waybills,
			$tracking,
			implode( '; ', array_unique( $reasons ) )
		);
	}

	/**
	 * Voids every WINIT order created for the reference that is not voided yet. Voiding an
	 * order that is already voided succeeds.
	 *
	 * @param string $reference Merchant order reference.
	 * @throws ApiException When an order cannot be voided, or WINIT is still voiding it.
	 */
	public function cancel_outbound_order( string $reference ): void {
		$orders = $this->find_orders( $reference );

		if ( array() === $orders ) {
			throw new ApiException( new ApiError( ApiError::CODE_NOT_FOUND, 'WINIT has no outbound order for this reference.' ) );
		}

		foreach ( $orders as $number => $status ) {
			if ( self::STATUS_VOIDED === $status ) {
				continue;
			}

			if ( self::STATUS_VOIDING === $status ) {
				throw new ApiException( new ApiError( ApiError::CODE_SERVER, 'WINIT is still voiding the order. Check again in a few minutes.' ) );
			}

			if ( ! in_array( $status, self::VOIDABLE_STATUSES, true ) ) {
				throw new ApiException( new ApiError( ApiError::CODE_NOT_CANCELLABLE, sprintf( 'WINIT cannot void an order in status %s: only orders not yet packed can be voided.', $status ) ) );
			}

			try {
				$this->transport->call( Endpoints::ACTION_VOID_OUTBOUND, array( 'outboundOrderNum' => (string) $number ) );
			} catch ( ApiException $e ) {
				if ( self::CODE_VOIDING !== $e->get_error()->get_carrier_code() ) {
					throw $e;
				}

				// Not final until the order reaches VO: retryable, so the caller asks again later.
				$error = $e->get_error();
				throw new ApiException( new ApiError( ApiError::CODE_SERVER, 'WINIT is still voiding the order. Check again in a few minutes.', $error->get_http_status(), $error->get_carrier_code() ), $e );
			}
		}
	}

	/**
	 * Warehouse and carrier events of every parcel, oldest first.
	 *
	 * @param string $reference Merchant order reference.
	 * @return TrackingEvent[]
	 * @throws ApiException When the call fails.
	 */
	public function get_tracking( string $reference ): array {
		$events = array();

		foreach ( array_chunk( array_map( 'strval', array_keys( $this->find_orders( $reference ) ) ), self::TRACKING_BATCH ) as $numbers ) {
			$data = $this->transport->call( Endpoints::ACTION_TRACKING, array( 'trackingnos' => implode( ',', $numbers ) ) );

			foreach ( self::rows( $data ) as $parcel ) {
				$tracking_number = self::text( $parcel, 'trackingNo' );

				foreach ( self::rows( $parcel['trace'] ?? null ) as $raw ) {
					$event = $this->tracking_event( $raw, $tracking_number );

					if ( null !== $event ) {
						$events[] = $event;
					}
				}
			}
		}

		usort(
			$events,
			static function ( TrackingEvent $a, TrackingEvent $b ): int {
				return $a->get_occurred_at() <=> $b->get_occurred_at();
			}
		);

		return $events;
	}

	/**
	 * WINIT orders created for a reference, number => status, voided ones included.
	 *
	 * @param string $reference Merchant order reference.
	 * @return array<string, string>
	 * @throws ApiException When the call fails.
	 */
	private function find_orders( string $reference ): array {
		$beijing = new DateTimeZone( '+08:00' );
		$today   = ( new DateTimeImmutable( '@' . $this->transport->now() ) )->setTimezone( $beijing );

		$data = $this->transport->call(
			Endpoints::ACTION_ORDER_LIST,
			array(
				'sellerOrderNo'        => $reference,
				'dateOrderedStartDate' => $today->modify( '-' . self::LOOKUP_DAYS . ' days' )->format( 'Y-m-d' ),
				// One day ahead: the time zone of the submit date is not documented.
				'dateOrderedEndDate'   => $today->modify( '+1 day' )->format( 'Y-m-d' ),
				// ALL: by default WINIT leaves voided orders out.
				'status'               => 'ALL',
				'pageSize'             => (string) self::LOOKUP_PAGE_SIZE,
				'pageNum'              => '1',
			)
		);

		$orders = array();

		foreach ( self::rows( is_array( $data ) ? ( $data['list'] ?? null ) : null ) as $row ) {
			$number = self::text( $row, 'documentNo' );

			if ( '' !== $number && self::text( $row, 'sellerOrderNo' ) === $reference ) {
				$orders[ $number ] = self::text( $row, 'status' );
			}
		}

		return $orders;
	}

	/**
	 * Detail of one WINIT order. WINIT answers with a one-page list.
	 *
	 * @param string $number WINIT order number.
	 * @return array<string, mixed>
	 * @throws ApiException When the call fails.
	 */
	private function order_detail( string $number ): array {
		$data = $this->transport->call( Endpoints::ACTION_ORDER_DETAIL, array( 'outboundOrderNum' => $number ) );
		$rows = self::rows( is_array( $data ) ? ( $data['list'] ?? null ) : null );

		foreach ( $rows as $row ) {
			if ( self::text( $row, 'outboundOrderNum' ) === $number ) {
				return $row;
			}
		}

		return $rows[0] ?? array();
	}

	/**
	 * One state for a reference that WINIT may have split into several orders.
	 *
	 * Voided orders are ignored while another order remains. Then the most urgent state wins:
	 * exception, unknown, processing, accepted.
	 *
	 * @param array<string, string> $statuses WINIT order number => status.
	 */
	private static function aggregate_state( array $statuses ): string {
		$active = array_filter(
			$statuses,
			static function ( string $status ): bool {
				return self::STATUS_VOIDED !== $status;
			}
		);

		if ( array() === $active ) {
			return OrderStatus::STATE_FAILED;
		}

		$states = array_map(
			static function ( string $status ): string {
				return self::ORDER_STATES[ $status ] ?? OrderStatus::STATE_UNKNOWN;
			},
			$active
		);

		foreach ( array( OrderStatus::STATE_EXCEPTION, OrderStatus::STATE_UNKNOWN, OrderStatus::STATE_PROCESSING ) as $state ) {
			if ( in_array( $state, $states, true ) ) {
				return $state;
			}
		}

		return OrderStatus::STATE_ACCEPTED;
	}

	/**
	 * Builds a tracking event from one trace entry, or null when it has no usable time.
	 *
	 * Warehouse events (type S) are mapped by their status code. Carrier events (type V) are
	 * mapped by their documented scan type, since their own codes are the carrier's. The time
	 * comes from `dateTimestamp` (epoch milliseconds): `date` is local time in a zone WINIT
	 * does not give.
	 *
	 * @param array<string, mixed> $raw             Trace entry.
	 * @param string               $tracking_number Tracking number of the parcel.
	 */
	private function tracking_event( array $raw, string $tracking_number ): ?TrackingEvent {
		$timestamp = $raw['dateTimestamp'] ?? null;

		if ( ! is_numeric( $timestamp ) ) {
			return null;
		}

		$code      = self::text( $raw, 'eventCode' );
		$scan_type = self::text( $raw, 'trackingType' );
		$key       = 'V' === self::text( $raw, 'type' ) && '' !== $scan_type ? $scan_type : $code;

		$description = self::text( $raw, 'eventDescription' );

		return new TrackingEvent(
			new DateTimeImmutable( '@' . intdiv( (int) $timestamp, 1000 ) ),
			$this->tracking_map->status_for( $key ),
			'' !== $description ? $description : self::text( $raw, 'eventStatus' ),
			self::text( $raw, 'location' ),
			'' !== $code ? $code : $scan_type,
			$tracking_number
		);
	}

	/**
	 * Country of a warehouse from the first two letters of its code (USWC, AUME, DE0001), as
	 * WINIT advises; UK means GB. Empty when the code does not start with two letters.
	 *
	 * @param string $code Warehouse code.
	 */
	private static function warehouse_country( string $code ): string {
		if ( 1 !== preg_match( '/^([A-Z]{2})/', strtoupper( $code ), $match ) ) {
			return '';
		}

		return 'UK' === $match[1] ? 'GB' : $match[1];
	}

	/**
	 * Raw warehouse rows from queryWarehouse.
	 *
	 * @return array<int, array<string, mixed>>
	 * @throws ApiException When the call fails.
	 */
	private function warehouse_rows(): array {
		return array_values(
			array_filter(
				self::rows( $this->transport->call( Endpoints::ACTION_WAREHOUSES, array() ) ),
				static function ( array $row ): bool {
					return '' !== self::text( $row, 'warehouseCode' );
				}
			)
		);
	}

	/**
	 * The merchandise lines. Each line carries its unit price in `salesAmount` (WINIT,
	 * 2026-12-04: the line value is the selling price per unit) when every line has a price
	 * within WINIT's range and the order a currency: WINIT wants it on all lines or none.
	 *
	 * @param OutboundOrderRequest $request The order.
	 * @return array<int, array<string, string>>
	 * @throws ApiException On a pallet line.
	 */
	private static function merchandise_list( OutboundOrderRequest $request ): array {
		$items  = array_map( array( self::class, 'merchandise' ), $request->get_lines() );
		$prices = array();

		foreach ( $request->get_lines() as $line ) {
			$price = null === $line->get_unit_price() ? null : round( $line->get_unit_price(), 2 );

			if ( '' === $request->get_currency() || null === $price || $price < 0.01 || $price > 999999.99 ) {
				return $items;
			}

			$prices[] = number_format( $price, 2, '.', '' );
		}

		foreach ( $prices as $index => $price ) {
			$items[ $index ]['salesAmount'] = $price;
		}

		return $items;
	}

	/**
	 * One merchandise line.
	 *
	 * Pieces go in `quantity`. Boxes use WINIT's carton fields: `skuType` BOX and the number of
	 * cartons in `outboundQuantity` (WINIT forbids sending both quantities). WINIT has no
	 * pallet unit.
	 *
	 * @param OrderLine $line Order line.
	 * @return array<string, string>
	 * @throws ApiException On a pallet line.
	 */
	private static function merchandise( OrderLine $line ): array {
		$item = array( 'merchandiseCode' => $line->get_sku() );

		switch ( $line->get_unit() ) {
			case OrderLine::UNIT_BOX:
				$item['skuType']          = 'BOX';
				$item['outboundQuantity'] = (string) $line->get_quantity();
				break;
			case OrderLine::UNIT_PALLET:
				throw new ApiException( new ApiError( ApiError::CODE_VALIDATION, 'WINIT outbound orders cannot ship whole pallets.' ) );
			default:
				$item['quantity'] = (string) $line->get_quantity();
		}

		return $item;
	}

	/**
	 * Order sales amount (goods only, 0.01–999999.99), when every line has a price and the
	 * order a currency; null otherwise.
	 *
	 * @param OutboundOrderRequest $request The order.
	 */
	private static function sales_amount( OutboundOrderRequest $request ): ?string {
		if ( '' === $request->get_currency() ) {
			return null;
		}

		$total = 0.0;

		foreach ( $request->get_lines() as $line ) {
			if ( null === $line->get_unit_price() ) {
				return null;
			}

			$total += $line->get_unit_price() * $line->get_quantity();
		}

		$total = round( $total, 2 );

		return $total >= 0.01 && $total <= 999999.99 ? number_format( $total, 2, '.', '' ) : null;
	}

	/**
	 * Turns control characters (NUL, CR, LF, tabs…), which break WINIT's signature check, into
	 * spaces, removes the characters WINIT warns about (quotes, backslashes, semicolons: its
	 * advice of 2026-12-04 is to remove them), collapses spaces and trims the result.
	 *
	 * @param string $value Raw text.
	 */
	private static function clean( string $value ): string {
		$value = (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', $value );
		$value = str_replace( array( "'", '"', '\\', ';' ), '', $value );

		return trim( (string) preg_replace( '/ {2,}/', ' ', $value ) );
	}

	/**
	 * A scalar member as a string, or empty.
	 *
	 * @param array<string, mixed> $row Source object.
	 * @param string               $key Member name.
	 */
	private static function text( array $row, string $key ): string {
		return isset( $row[ $key ] ) && is_scalar( $row[ $key ] ) ? trim( (string) $row[ $key ] ) : '';
	}

	/**
	 * The array members of a list, or none.
	 *
	 * @param mixed $value Raw list.
	 * @return array<int, array<string, mixed>>
	 */
	private static function rows( $value ): array {
		return is_array( $value ) ? array_values( array_filter( $value, 'is_array' ) ) : array();
	}
}
