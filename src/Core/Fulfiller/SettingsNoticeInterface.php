<?php
/**
 * Optional capability: a notice at the end of the fulfiller's settings page.
 *
 * @package Wareferry\Winit
 */

namespace Wareferry\Winit\Core\Fulfiller;

defined( 'ABSPATH' ) || exit;

/**
 * For text that belongs to the whole settings page, not to one field, such as the trademark
 * notice of the service the fulfiller connects to. Shown once, after the settings.
 */
interface SettingsNoticeInterface {

	/**
	 * Plain text (it is escaped); an empty string shows nothing.
	 */
	public function settings_notice(): string;
}
