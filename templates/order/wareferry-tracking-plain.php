<?php
/**
 * Tracking numbers of an order's shipment (plain-text emails).
 *
 * Override in yourtheme/wareferry-for-winit/order/wareferry-tracking-plain.php.
 *
 * @package Wareferry\Winit
 *
 * @var WC_Order                                                        $order
 * @var array<int, array{number: string, carrier: string, url: string}> $tracking
 * @var string                                                          $fulfiller_name
 */

defined( 'ABSPATH' ) || exit;

echo "\n" . esc_html( wc_strtoupper( __( 'Shipment tracking', 'wareferry-for-winit' ) ) ) . "\n\n";

foreach ( $tracking as $wfwinit_item ) {
	echo esc_html( $wfwinit_item['number'] );
	if ( '' !== $wfwinit_item['carrier'] ) {
		echo ' (' . esc_html( $wfwinit_item['carrier'] ) . ')';
	}
	if ( '' !== $wfwinit_item['url'] ) {
		echo ': ' . esc_url( $wfwinit_item['url'] );
	}
	echo "\n";
}

echo "\n";
