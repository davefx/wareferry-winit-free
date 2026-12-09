<?php
/**
 * WINIT fulfiller adapter.
 *
 * @package Wareferry\Winit
 */

namespace Wareferry\Winit\Fulfiller;

use Wareferry\Winit\Core\Fulfilment\FulfilmentClientInterface;
use Wareferry\Winit\Core\Fulfiller\FulfillerInterface;
use Wareferry\Winit\Core\Http\LoggingHttpClient;
use Wareferry\Winit\Core\Http\WpHttpClient;
use Wareferry\Winit\Core\Support\Logger;
use Wareferry\Winit\Fulfiller\Api\WinitTransport;
use Wareferry\Winit\Fulfiller\Auth\Credentials;

defined( 'ABSPATH' ) || exit;

/**
 * Plugs WINIT's overseas-warehouse open API into the shared core.
 */
final class WinitFulfiller implements FulfillerInterface {

	/**
	 * Fulfiller id.
	 */
	public function id(): string {
		return 'winit';
	}

	/**
	 * Fulfiller brand name.
	 */
	public function name(): string {
		return 'WINIT';
	}

	/**
	 * Plugin name.
	 */
	public function plugin_name(): string {
		return 'Wareferry for WINIT';
	}

	/**
	 * WINIT's shipperOrderNo takes up to 40 characters.
	 */
	public function reference_max_length(): int {
		return WinitClient::MAX_REFERENCE_LENGTH;
	}

	/**
	 * Seller and developer app credentials.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function settings_fields(): array {
		return array(
			'winit_title'   => array(
				'title'       => __( 'WINIT account', 'wareferry-for-winit' ),
				'type'        => 'title',
				'description' => __( 'Create an app on WINIT\'s developer portal (developer.winit.com.cn) to get its client ID, client secret and platform code, and authorise it with your WINIT seller account. Sandbox apps are under "Sandbox test" in the portal.', 'wareferry-for-winit' ),
			),
			'environment'   => array(
				'title'   => __( 'Environment', 'wareferry-for-winit' ),
				'type'    => 'select',
				'default' => Credentials::ENV_SANDBOX,
				'options' => array(
					Credentials::ENV_SANDBOX    => __( 'Sandbox (testing)', 'wareferry-for-winit' ),
					Credentials::ENV_PRODUCTION => __( 'Production', 'wareferry-for-winit' ),
				),
			),
			'app_key'       => array(
				'title'       => __( 'Seller account (app_key)', 'wareferry-for-winit' ),
				'type'        => 'text',
				'description' => __( 'The login of your WINIT seller account, exactly as WINIT shows it: it is case-sensitive.', 'wareferry-for-winit' ),
			),
			'token'         => array(
				'title'       => __( 'Seller token', 'wareferry-for-winit' ),
				'type'        => 'password',
				'description' => __( 'From your WINIT seller account (Personal centre → System settings → Get token) or from authorising the app. It stays valid until you revoke the authorisation; refreshing the token invalidates every app authorisation.', 'wareferry-for-winit' ),
			),
			'client_id'     => array(
				'title' => __( 'Client ID', 'wareferry-for-winit' ),
				'type'  => 'text',
			),
			'client_secret' => array(
				'title' => __( 'Client secret', 'wareferry-for-winit' ),
				'type'  => 'password',
			),
			'platform'      => array(
				'title'       => __( 'Platform code', 'wareferry-for-winit' ),
				'type'        => 'text',
				'description' => __( 'The app code given when the app was created.', 'wareferry-for-winit' ),
			),
		);
	}

	/**
	 * Secret keys.
	 *
	 * @return string[]
	 */
	public function secret_fields(): array {
		return array( 'token', 'client_secret' );
	}

	/**
	 * Builds the real client from the stored settings.
	 *
	 * @param array<string, string> $settings Stored settings and secrets.
	 * @param Logger                $logger   Logger for API traffic.
	 */
	public function create_client( array $settings, Logger $logger ): FulfilmentClientInterface {
		$environment = Credentials::ENV_PRODUCTION === ( $settings['environment'] ?? '' ) ? Credentials::ENV_PRODUCTION : Credentials::ENV_SANDBOX;

		$credentials = new Credentials(
			$environment,
			$settings['app_key'] ?? '',
			$settings['token'] ?? '',
			$settings['client_id'] ?? '',
			$settings['client_secret'] ?? '',
			$settings['platform'] ?? ''
		);

		$http = new LoggingHttpClient( new WpHttpClient( 'wareferry-for-winit/' . WFWINIT_VERSION ), $logger );

		return new WinitClient( new WinitTransport( $credentials, $http ), $settings['warehouse_code'] ?? '' );
	}

	/**
	 * Words that identify a WINIT connector in a REST key description.
	 *
	 * @return string[]
	 */
	public function pull_connector_hints(): array {
		return array( 'winit', '万邑通', '万邑联' );
	}

	/**
	 * Privacy destination.
	 */
	public function privacy_destination(): string {
		return __( 'WINIT\'s open API servers (openapi.winit.com.cn)', 'wareferry-for-winit' );
	}
}
