<?php
/**
 * WINIT tracking event codes.
 *
 * @package Wareferry\Winit
 */

namespace Wareferry\Winit\Fulfiller;

use Wareferry\Winit\Core\Fulfilment\Dto\TrackingEvent;
use Wareferry\Winit\Core\Fulfilment\TrackingStatusMap;

defined( 'ABSPATH' ) || exit;

/**
 * The WINIT tracking codes the plugin knows how to read (docs/WINIT-API-SPEC.md §5.5, §5.6).
 *
 * Two kinds of code feed the map:
 * - warehouse events (`type` S) carry an outbound order status code in `eventCode`;
 * - carrier events (`type` V) carry the carrier's raw `eventCode`, which WINIT does not define,
 *   and a documented scan type in `trackingType`. The client looks carrier events up by their
 *   scan type.
 *
 * Carrier codes seen in the examples (AS, GAO, MA, OF, PC, RD) are not defined anywhere, so they
 * are not here: they come out as `unknown` and keep their raw code. Sites can map them with the
 * `wfwinit_tracking_status_map` filter. See docs/API-QUESTIONS.md.
 */
final class TrackingCodes {

	/**
	 * Code => status.
	 *
	 * Outbound status codes (id/275), plus SO ("order submitted") and DIC ("dispatch complete"),
	 * which only appear in the tracking examples with those names. DSC (destruction complete)
	 * is left out: it ends a destruction order, which this plugin never sends.
	 *
	 * Scan types (id/56, completed by WINIT on 2026-12-04): BeforeMscan order placed, Mscan
	 * manifest scan, Ascan online (registered or received by the carrier), ATTscan first
	 * delivery attempt, InTransit, Dscan delivered, RDscan delivery failed (final), Rscan
	 * delivery failed, Exception.
	 */
	public const KNOWN = array(
		'SO'          => TrackingEvent::STATUS_CREATED,
		'DR'          => TrackingEvent::STATUS_CREATED,
		'CFI'         => TrackingEvent::STATUS_CREATED,
		'CF'          => TrackingEvent::STATUS_CREATED,
		'PKC'         => TrackingEvent::STATUS_CREATED,
		'PAC'         => TrackingEvent::STATUS_CREATED,
		'TSC'         => TrackingEvent::STATUS_CREATED,
		'DIC'         => TrackingEvent::STATUS_PICKED_UP,
		'OBC'         => TrackingEvent::STATUS_PICKED_UP,
		'HPO'         => TrackingEvent::STATUS_PICKED_UP,
		'DLI'         => TrackingEvent::STATUS_IN_TRANSIT,
		'DLC'         => TrackingEvent::STATUS_DELIVERED,
		'DLF'         => TrackingEvent::STATUS_EXCEPTION,
		'EX'          => TrackingEvent::STATUS_EXCEPTION,
		'VOI'         => TrackingEvent::STATUS_CANCELLED,
		'VO'          => TrackingEvent::STATUS_CANCELLED,
		'BeforeMscan' => TrackingEvent::STATUS_CREATED,
		'Mscan'       => TrackingEvent::STATUS_CREATED,
		'Ascan'       => TrackingEvent::STATUS_PICKED_UP,
		'ATTscan'     => TrackingEvent::STATUS_OUT_FOR_DELIVERY,
		'InTransit'   => TrackingEvent::STATUS_IN_TRANSIT,
		'Dscan'       => TrackingEvent::STATUS_DELIVERED,
		'RDscan'      => TrackingEvent::STATUS_RETURNED,
		'Rscan'       => TrackingEvent::STATUS_EXCEPTION,
		'Exception'   => TrackingEvent::STATUS_EXCEPTION,
	);

	/**
	 * A status map seeded with the known codes.
	 */
	public static function map(): TrackingStatusMap {
		return new TrackingStatusMap( self::KNOWN );
	}
}
