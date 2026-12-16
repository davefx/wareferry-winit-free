<?php
/**
 * WINIT API credentials.
 *
 * @package Wareferry\Winit
 */

namespace Wareferry\Winit\Fulfiller\Auth;

use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are plain text; every place that shows one escapes it there.

/**
 * The five credentials WINIT's open API needs (docs/WINIT-API-SPEC.md §3.1).
 *
 * - From the seller (万邑联 account): `app_key`, the seller's login, sent and signed; and the
 *   `token`, the key of the user signature `sign`. The token is never sent.
 * - From the developer app: `client_id`, sent but not signed; `client_secret`, the key of the
 *   app signature `client_sign`, never sent; and `platform`, the app code, sent and signed.
 *
 * Secrets are masked in var_dump/print_r output so they do not leak into logs by accident.
 */
final class Credentials {

	public const ENV_SANDBOX    = 'sandbox';
	public const ENV_PRODUCTION = 'production';

	/**
	 * Target environment.
	 *
	 * @var string
	 */
	private string $environment;

	/**
	 * Seller account (万邑联 login).
	 *
	 * @var string
	 */
	private string $app_key;

	/**
	 * Seller token (key of `sign`).
	 *
	 * @var string
	 */
	private string $token;

	/**
	 * Developer app id.
	 *
	 * @var string
	 */
	private string $client_id;

	/**
	 * Developer app secret (key of `client_sign`).
	 *
	 * @var string
	 */
	private string $client_secret;

	/**
	 * Developer app code.
	 *
	 * @var string
	 */
	private string $platform;

	/**
	 * Constructor.
	 *
	 * @param string $environment   One of the ENV_* constants.
	 * @param string $app_key       Seller account.
	 * @param string $token         Seller token.
	 * @param string $client_id     App id.
	 * @param string $client_secret App secret.
	 * @param string $platform      App code.
	 * @throws InvalidArgumentException On an unknown environment.
	 */
	public function __construct( string $environment, string $app_key, string $token, string $client_id, string $client_secret, string $platform ) {
		if ( ! in_array( $environment, array( self::ENV_SANDBOX, self::ENV_PRODUCTION ), true ) ) {
			throw new InvalidArgumentException( sprintf( 'Unknown environment "%s".', $environment ) );
		}

		$this->environment   = $environment;
		$this->app_key       = trim( $app_key );
		$this->token         = trim( $token );
		$this->client_id     = trim( $client_id );
		$this->client_secret = trim( $client_secret );
		$this->platform      = trim( $platform );
	}

	/**
	 * Target environment.
	 */
	public function get_environment(): string {
		return $this->environment;
	}

	/**
	 * Whether this targets the sandbox.
	 */
	public function is_sandbox(): bool {
		return self::ENV_SANDBOX === $this->environment;
	}

	/**
	 * Seller account.
	 */
	public function get_app_key(): string {
		return $this->app_key;
	}

	/**
	 * Seller token.
	 */
	public function get_token(): string {
		return $this->token;
	}

	/**
	 * App id.
	 */
	public function get_client_id(): string {
		return $this->client_id;
	}

	/**
	 * App secret.
	 */
	public function get_client_secret(): string {
		return $this->client_secret;
	}

	/**
	 * App code.
	 */
	public function get_platform(): string {
		return $this->platform;
	}

	/**
	 * Whether every credential is present: WINIT requires all five on every request.
	 */
	public function is_complete(): bool {
		return array() === $this->missing();
	}

	/**
	 * The credentials that are still empty, named as the settings screen names them.
	 *
	 * @return string[]
	 */
	public function missing(): array {
		$names = array(
			'seller account' => $this->app_key,
			'token'          => $this->token,
			'client ID'      => $this->client_id,
			'client secret'  => $this->client_secret,
			'platform code'  => $this->platform,
		);

		return array_keys( array_filter( $names, static fn( string $value ): bool => '' === $value ) );
	}

	/**
	 * Masks a secret for display: keeps the last four characters at most.
	 *
	 * @param string $secret Secret to mask.
	 */
	public static function mask( string $secret ): string {
		$length = strlen( $secret );

		if ( 0 === $length ) {
			return '';
		}

		if ( $length <= 8 ) {
			return str_repeat( '•', $length );
		}

		return str_repeat( '•', $length - 4 ) . substr( $secret, -4 );
	}

	/**
	 * Debug representation with every secret masked.
	 *
	 * @return array<string, string>
	 */
	public function __debugInfo(): array {
		return array(
			'environment'   => $this->environment,
			'app_key'       => $this->app_key,
			'token'         => self::mask( $this->token ),
			'client_id'     => $this->client_id,
			'client_secret' => self::mask( $this->client_secret ),
			'platform'      => $this->platform,
		);
	}
}
