<?php
/**
 * WINIT service URLs, actions and versions.
 *
 * @package Wareferry\Winit
 */

namespace Wareferry\Winit\Fulfiller\Api;

use Wareferry\Winit\Fulfiller\Auth\Credentials;

defined( 'ABSPATH' ) || exit;

/**
 * Where to send each request and what to call it.
 *
 * WINIT has one service URL per environment; the operation is chosen by the `action`
 * parameter (docs/WINIT-API-SPEC.md §2 and §5).
 */
final class Endpoints {

	public const URL_PRODUCTION = 'https://openapi.winit.com.cn/openapi/service';
	public const URL_SANDBOX    = 'https://sandboxopenapi.winit.com.cn/openapi/service';

	public const ACTION_CREATE_OUTBOUND = 'wh.outbound.createSubmittedOrder';
	public const ACTION_ORDER_DETAIL    = 'queryOutboundOrder';
	public const ACTION_ORDER_LIST      = 'queryOutboundOrderList';
	public const ACTION_VOID_OUTBOUND   = 'voidOutboundOrder';
	public const ACTION_TRACKING        = 'tracking.getOrderVerdorTracking';
	public const ACTION_WAREHOUSES      = 'queryWarehouse';
	public const ACTION_DELIVERY_WAYS   = 'queryDeliveryWay';
	public const ACTION_BATCH_STOCK     = 'winit.inventory.type.batch.query';
	public const ACTION_ESTIMATE_FEE    = 'wh.outbound.calcDeliveryFee';

	/**
	 * Version of the order-creation operation: 2.0, since 1.0 was due to be retired in June 2023.
	 */
	public const VERSION_CREATE_OUTBOUND = '2.0';

	/**
	 * Version sent with every other operation. The docs give 1.0 as the common parameter's
	 * example and in the order list example, and no other version for these operations.
	 * TODO: confirm with WINIT (docs/API-QUESTIONS.md).
	 */
	public const VERSION_DEFAULT = '1.0';

	private const VERSIONS = array(
		self::ACTION_CREATE_OUTBOUND => self::VERSION_CREATE_OUTBOUND,
	);

	/**
	 * Service URL for an environment.
	 *
	 * @param string $environment One of the Credentials::ENV_* constants.
	 */
	public static function url( string $environment ): string {
		return Credentials::ENV_PRODUCTION === $environment ? self::URL_PRODUCTION : self::URL_SANDBOX;
	}

	/**
	 * Version to send with an action.
	 *
	 * @param string $action One of the ACTION_* constants.
	 */
	public static function version( string $action ): string {
		return self::VERSIONS[ $action ] ?? self::VERSION_DEFAULT;
	}
}
