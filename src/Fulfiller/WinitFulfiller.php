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
				'description' => __( 'The plugin connects through your own app on WINIT\'s developer portal, so its secret stays in your store. 1) Sign in to developer.winit.com.cn with your WINIT seller account and create an app under My apps (我的应用). 2) Copy its client ID, client secret and app code. 3) In the app\'s Manage page, open Get authorisation link (获取授权链接), sign in as the seller and copy the account and token it shows. 4) Enter the five values below, save and test the connection. Sandbox apps are under Sandbox test (沙箱测试). Step by step: https://wareferry.com/support/manual/#winit', 'wareferry-for-winit' ),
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
				'description' => __( 'The token shown after you open your app\'s authorisation link and sign in as the seller. It stays valid until you revoke the authorisation; refreshing the token in WINIT invalidates every app authorisation, and you would have to authorise the app again.', 'wareferry-for-winit' ),
			),
			'client_id'     => array(
				'title'       => __( 'Client ID', 'wareferry-for-winit' ),
				'type'        => 'text',
				'description' => __( 'From your own app on WINIT\'s developer portal (My apps → Manage).', 'wareferry-for-winit' ),
			),
			'client_secret' => array(
				'title'       => __( 'Client secret', 'wareferry-for-winit' ),
				'type'        => 'password',
				'description' => __( 'From your own app on WINIT\'s developer portal. Keep it private: it signs every request.', 'wareferry-for-winit' ),
			),
			'platform'      => array(
				'title'       => __( 'Platform code', 'wareferry-for-winit' ),
				'type'        => 'text',
				'description' => __( 'The app code (应用Code) of your own app, set when it was created.', 'wareferry-for-winit' ),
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
