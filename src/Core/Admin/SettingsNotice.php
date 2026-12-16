<?php
/**
 * The fulfiller's own notice at the end of its settings page.
 *
 * @package Wareferry\Winit
 */

namespace Wareferry\Winit\Core\Admin;

use Wareferry\Winit\Core\Fulfiller\FulfillerInterface;
use Wareferry\Winit\Core\Fulfiller\SettingsNoticeInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Renders SettingsNoticeInterface::settings_notice() as one paragraph.
 */
final class SettingsNotice {

	/**
	 * The notice as HTML, or '' when the fulfiller has none.
	 *
	 * @param FulfillerInterface $fulfiller The plugin's fulfiller.
	 */
	public static function html( FulfillerInterface $fulfiller ): string {
		if ( ! $fulfiller instanceof SettingsNoticeInterface ) {
			return '';
		}

		$notice = $fulfiller->settings_notice();
		if ( '' === $notice ) {
			return '';
		}

		return '<p class="wareferry-settings-notice description">' . esc_html( $notice ) . '</p>';
	}
}
