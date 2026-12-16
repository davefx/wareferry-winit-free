<?php
/**
 * WINIT open API transport.
 *
 * @package Wareferry\Winit
 */

namespace Wareferry\Winit\Fulfiller\Api;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Wareferry\Winit\Core\Fulfilment\ApiException;
use Wareferry\Winit\Core\Fulfilment\Dto\ApiError;
use Wareferry\Winit\Core\Http\HttpClientInterface;
use Wareferry\Winit\Core\Http\HttpResponse;
use Wareferry\Winit\Fulfiller\Auth\Credentials;
use Wareferry\Winit\Fulfiller\Auth\Signer;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are plain text; every place that shows one escapes it there.

/**
 * Sends one business call to WINIT's open API and unwraps the answer.
 *
 * Request (docs/WINIT-API-SPEC.md §4):
 * - POST to the environment's single service URL, with a raw JSON body, UTF-8. POST and the
 *   JSON body come from WINIT's official Java demo; the API pages only say "http".
 * - The body carries the system parameters (action, app_key, client_id, format, platform,
 *   sign_method, timestamp, version), both signatures (sign, client_sign) and `data`, the
 *   business parameters as a JSON object. `data` is embedded byte for byte as it was signed.
 * - `language` is not sent: WINIT then answers in English.
 *
 * Response: {"code": "0", "msg": "…", "data": …} on success; any other code is an error, with
 * the reason in `msg`. `code` comes as a string or a number depending on the operation.
 */
final class WinitTransport {

	/**
	 * Offset, in hours, of the timestamps we send.
	 *
	 * TODO: WINIT does not document the time zone of `timestamp` nor the allowed skew. Beijing
	 * time (UTC+8) is the zone the rest of its API uses, so it is the assumption here. See
	 * docs/API-QUESTIONS.md.
	 */
	private const TZ_OFFSET = 8;

	/**
	 * WINIT's "not authorised" code: the seller has not authorised the app (docs/WINIT-API-SPEC.md §4.4).
	 */
	private const NOT_AUTHORISED = '03010250014';

	/**
	 * Signature failed.
	 */
	private const SIGNATURE_FAILED = '03010250005';

	/**
	 * WINIT's code for a seller order number (shipperOrderNo) that was already used, with
	 * isRepeat = N. Undocumented; observed in the sandbox on 2026-11-30.
	 */
	private const DUPLICATE_ORDER = '02020240140';

	private const FORMAT       = 'json';
	private const MAX_ATTEMPTS = 3;
	private const TIMEOUT      = 20;

	/**
	 * WINIT error codes by normalised code (docs/WINIT-API-SPEC.md §4.4). Unlisted codes are
	 * CODE_UNKNOWN.
	 */
	private const ERROR_CODES = array(
		// Platform value does not match the app, app (client_id) does not exist, app_key not
		// found, signature failed, not authorised, authorisation expired.
		ApiError::CODE_AUTHENTICATION  => array( '02010250132', '02010250152', '03010250001', '03010250005', '03010250014', '03010250015' ),
		ApiError::CODE_RATE_LIMITED    => array( '03010250004' ),
		// System error or exception, service access error, timeout, maintenance, system or
		// database busy.
		ApiError::CODE_SERVER          => array( '01010250001', '01020240001', '01010250002', '01010250004', '01010250005', '01033502001', '01033502002' ),
		// Interface version does not exist; WINIT product (service) missing or offline.
		ApiError::CODE_CONFIGURATION   => array( '01010250006', '02010250130', '02020240301', '02020240305' ),
		ApiError::CODE_NOT_FOUND       => array( '02010250075', '02010250442' ),
		ApiError::CODE_NOT_CANCELLABLE => array( '02010250092', '02020240223' ),
		ApiError::CODE_VALIDATION      => array(
			// Invalid JSON, empty field, length, type, date range, email, digits, contract,
			// ranges, alphanumeric only.
			'03010250002',
			'01010250003',
			'02010250001',
			'02010250002',
			'02010250003',
			'02010250004',
			'02010250005',
			'02010250048',
			'02010250049',
			'02010250079',
			'02010250119',
			'02010250305',
			'02010250381',
			'02010250439',
			// No product for the address, product restrictions (weight, splitting, age).
			'01001201620',
			'01040240392',
			'02020240176',
			'02020240185',
			'02020240329',
			// Recipient: country, postcode, address, state, numeric buyer name.
			'02020240022',
			'02020240192',
			'02020240303',
			'02020240401',
			'02020240404',
			'02020240412',
			'02020240186',
			// Seller order number already used (observed in the sandbox, 2026-11-30).
			self::DUPLICATE_ORDER,
		),
	);

	/**
	 * Credentials.
	 *
	 * @var Credentials
	 */
	private Credentials $credentials;

	/**
	 * HTTP client.
	 *
	 * @var HttpClientInterface
	 */
	private HttpClientInterface $http;

	/**
	 * Returns the current Unix time.
	 *
	 * @var callable(): int
	 */
	private $clock;

	/**
	 * Waits between retries; receives the delay in milliseconds.
	 *
	 * @var callable(int): void
	 */
	private $sleeper;

	/**
	 * Constructor.
	 *
	 * @param Credentials                $credentials Credentials.
	 * @param HttpClientInterface        $http        HTTP client.
	 * @param (callable(): int)|null     $clock       Time source (tests pass their own).
	 * @param (callable(int): void)|null $sleeper     Waits between retries (tests pass their own).
	 */
	public function __construct( Credentials $credentials, HttpClientInterface $http, ?callable $clock = null, ?callable $sleeper = null ) {
		$this->credentials = $credentials;
		$this->http        = $http;
		$this->clock       = $clock ?? 'time';
		$this->sleeper     = $sleeper ?? static function ( int $milliseconds ): void {
			usleep( $milliseconds * 1000 );
		};
	}

	/**
	 * Current Unix time, from the injected clock.
	 */
	public function now(): int {
		return (int) ( $this->clock )();
	}

	/**
	 * Calls an action and returns the `data` member of a successful answer.
	 *
	 * @param string                   $action    Action (see Endpoints::ACTION_*).
	 * @param array<int|string, mixed> $data      Business parameters.
	 * @param bool                     $retryable Whether repeating the call is harmless. Order
	 *                                            creation is not: a timeout may hide an order
	 *                                            WINIT did accept.
	 * @return mixed
	 * @throws ApiException When the call fails.
	 */
	public function call( string $action, array $data, bool $retryable = true ) {
		if ( ! $this->credentials->is_complete() ) {
			throw new ApiException( new ApiError( ApiError::CODE_CONFIGURATION, 'WINIT needs all five values from your own app and seller account. Missing: ' . implode( ', ', $this->credentials->missing() ) . '.' ) );
		}

		$attempt = 0;

		while ( true ) {
			++$attempt;

			try {
				return $this->call_once( $action, $data );
			} catch ( ApiException $e ) {
				if ( ! $retryable || $attempt >= self::MAX_ATTEMPTS || ! $e->get_error()->is_retryable() ) {
					throw $e;
				}

				( $this->sleeper )( 500 * ( 2 ** ( $attempt - 1 ) ) );
			}
		}
	}

	/**
	 * Builds the URL, headers and body of a call (exposed for tests and the request log).
	 *
	 * @param string                   $action Action.
	 * @param array<int|string, mixed> $data   Business parameters.
	 * @return array{url: string, body: string, headers: array<string, string>}
	 * @throws ApiException When the data cannot be encoded.
	 */
	public function build_request( string $action, array $data ): array {
		try {
			$data_json = Signer::encode_data( $data );
		} catch ( InvalidArgumentException $e ) {
			throw new ApiException( new ApiError( ApiError::CODE_VALIDATION, $e->getMessage() ), $e );
		}

		$timestamp = ( new DateTimeImmutable( '@' . $this->now() ) )
			->setTimezone( new DateTimeZone( sprintf( '%+03d:00', self::TZ_OFFSET ) ) )
			->format( 'Y-m-d H:i:s' );

		$signed = array(
			'action'      => $action,
			'app_key'     => $this->credentials->get_app_key(),
			'data'        => $data_json,
			'format'      => self::FORMAT,
			'platform'    => $this->credentials->get_platform(),
			'sign_method' => Signer::SIGN_METHOD,
			'timestamp'   => $timestamp,
			'version'     => Endpoints::version( $action ),
		);

		$params = array(
			'action'      => $action,
			'app_key'     => $signed['app_key'],
			'client_id'   => $this->credentials->get_client_id(),
			'client_sign' => Signer::sign( $signed, $this->credentials->get_client_secret() ),
			'data'        => $data_json,
			'format'      => self::FORMAT,
			'platform'    => $signed['platform'],
			'sign'        => Signer::sign( $signed, $this->credentials->get_token() ),
			'sign_method' => Signer::SIGN_METHOD,
			'timestamp'   => $timestamp,
			'version'     => $signed['version'],
		);

		return array(
			'url'     => Endpoints::url( $this->credentials->get_environment() ),
			'body'    => self::body( $params ),
			'headers' => array( 'Content-Type' => 'application/json; charset=UTF-8' ),
		);
	}

	/**
	 * Encodes the request body, with `data` inserted exactly as it was signed.
	 *
	 * @param array<string, string> $params Parameters; `data` is already JSON.
	 * @throws ApiException When a parameter cannot be encoded.
	 */
	private static function body( array $params ): string {
		$members = array();

		foreach ( $params as $name => $value ) {
			$encoded = 'data' === $name ? $value : wp_json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

			if ( ! is_string( $encoded ) ) {
				throw new ApiException( new ApiError( ApiError::CODE_VALIDATION, 'The request could not be encoded as JSON.' ) );
			}

			$members[] = '"' . $name . '":' . $encoded;
		}

		return '{' . implode( ',', $members ) . '}';
	}

	/**
	 * One attempt.
	 *
	 * @param string                   $action Action.
	 * @param array<int|string, mixed> $data   Business parameters.
	 * @return mixed
	 * @throws ApiException When the call fails.
	 */
	private function call_once( string $action, array $data ) {
		$request  = $this->build_request( $action, $data );
		$response = $this->http->post( $request['url'], $request['headers'], $request['body'], self::TIMEOUT );

		return self::unwrap( $response );
	}

	/**
	 * Turns a raw response into the `data` member, or an exception.
	 *
	 * WINIT does not document the HTTP status of its errors (its demo only reads 200 answers),
	 * so the envelope's `code` wins whenever there is one, and the HTTP status is only used
	 * when the body is not WINIT's JSON.
	 *
	 * @param HttpResponse $response Raw response.
	 * @return mixed
	 * @throws ApiException When the response is an error or cannot be understood.
	 */
	public static function unwrap( HttpResponse $response ) {
		if ( $response->is_transport_failure() ) {
			throw new ApiException( new ApiError( ApiError::CODE_TRANSPORT, 'Could not reach WINIT: ' . $response->get_error() ) );
		}

		$status  = $response->get_status();
		$decoded = json_decode( $response->get_body(), true );

		if ( is_array( $decoded ) && isset( $decoded['code'] ) && is_scalar( $decoded['code'] ) ) {
			$code = (string) $decoded['code'];

			if ( '0' === $code ) {
				return $decoded['data'] ?? null;
			}

			$message = isset( $decoded['msg'] ) && is_scalar( $decoded['msg'] ) && '' !== (string) $decoded['msg'] ? (string) $decoded['msg'] : 'WINIT rejected the request.';

			if ( self::NOT_AUTHORISED === $code ) {
				$message = self::not_authorised_message( $message );
			}

			if ( self::SIGNATURE_FAILED === $code ) {
				$message = 'WINIT could not verify the request. Check that the client secret is the one of your app and the token the one its authorisation gave; if the token was refreshed in WINIT after authorising, authorise the app again and enter the new token. (WINIT: ' . $message . ')';
			}

			// The core looks for "duplicate" to check whether an earlier send did arrive.
			if ( self::DUPLICATE_ORDER === $code ) {
				$message = 'Duplicate seller order number: ' . $message;
			}

			throw new ApiException( new ApiError( self::error_code( $code ), $message, $status, $code ) );
		}

		if ( 429 === $status ) {
			throw new ApiException( new ApiError( ApiError::CODE_RATE_LIMITED, 'Too many requests to WINIT.', $status ) );
		}

		if ( $status >= 500 ) {
			throw new ApiException( new ApiError( ApiError::CODE_SERVER, 'WINIT returned a server error.', $status ) );
		}

		throw new ApiException( new ApiError( ApiError::CODE_UNKNOWN, 'Unexpected response from WINIT.', $status ) );
	}

	/**
	 * Plain-text message for "not authorised". WINIT's own message is HTML with a link to
	 * authorise the app; the link is kept, and the usual cause is named: the seller account
	 * (app_key) is case-sensitive and must match the account that authorised the app.
	 *
	 * @param string $winit_message WINIT's message.
	 */
	private static function not_authorised_message( string $winit_message ): string {
		$message = 'WINIT says this seller account has not authorised this app. Enter the seller account exactly as WINIT shows it after authorising (it is case-sensitive) and the token it gives.';

		if ( preg_match( '/href="(https:\/\/[^"]+)"/', $winit_message, $match ) ) {
			$message .= ' To authorise the app, sign in to WINIT as the seller at: ' . html_entity_decode( $match[1], ENT_QUOTES );
		}

		return $message;
	}

	/**
	 * Normalised code for a WINIT error code.
	 *
	 * @param string $code WINIT code (not "0").
	 */
	private static function error_code( string $code ): string {
		foreach ( self::ERROR_CODES as $normalised => $codes ) {
			if ( in_array( $code, $codes, true ) ) {
				return $normalised;
			}
		}

		return ApiError::CODE_UNKNOWN;
	}
}
