<?php
/**
 * Tracking numbers of an order's shipment (HTML emails, My Account).
 *
 * Override in yourtheme/wareferry-for-winit/order/wareferry-tracking.php.
 *
 * @package Wareferry\Winit
 *
 * @var WC_Order                                                        $order
 * @var array<int, array{number: string, carrier: string, url: string}> $tracking
 * @var string                                                          $fulfiller_name
 */

defined( 'ABSPATH' ) || exit;
?>
<section class="wareferry-tracking" style="margin-bottom: 24px;">
	<h2><?php esc_html_e( 'Shipment tracking', 'wareferry-for-winit' ); ?></h2>
	<ul>
		<?php foreach ( $tracking as $wfwinit_item ) : ?>
			<li>
				<?php if ( '' !== $wfwinit_item['url'] ) : ?>
					<a href="<?php echo esc_url( $wfwinit_item['url'] ); ?>"><?php echo esc_html( $wfwinit_item['number'] ); ?></a>
				<?php else : ?>
					<?php echo esc_html( $wfwinit_item['number'] ); ?>
				<?php endif; ?>
				<?php if ( '' !== $wfwinit_item['carrier'] ) : ?>
					(<?php echo esc_html( $wfwinit_item['carrier'] ); ?>)
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
</section>
