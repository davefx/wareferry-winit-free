<?php
/**
 * WINIT request signature.
 *
 * @package Wareferry\Winit
 */

namespace Wareferry\Winit\Fulfiller\Auth;

use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are plain text; every place that shows one escapes it there.

/**
 * Signs requests to WINIT's open API (docs/WINIT-API-SPEC.md §3.2).
 *
 *     S    = name + value for action, app_key, data, format, platform, sign_method,
 *            timestamp and version, in that (ASCII) order, with no separators
 *     sign = upper( md5( secret + S + secret ) )
 *
 * The same formula gives two signatures: `sign` with the seller's token and `client_sign` with
 * the app's client_secret. `client_id`, `language`, `sign` and `client_sign` are not signed.
 *
 * `data` is signed as compact JSON with the keys of every object sorted (byte order, so
 * uppercase before lowercase), list order kept, null values dropped, and neither non-ASCII
 * characters nor slashes escaped. The transport sends that exact string inside the body.
 *
 * Key order: WINIT's written rule, its online signature tool and its official Java demo
 * (fastjson with MapSortField) all sort the keys of `data`, and this class follows them. The
 * docs' own worked example (id/6) only reproduces with its keys *unsorted*; it is kept as a
 * test vector to show that the formula is otherwise the same, and listed in
 * docs/API-QUESTIONS.md.
 */
final class Signer {

	public const SIGN_METHOD = 'md5';

	/**
	 * Parameters that take part in the signature, already in ASCII order.
	 */
	public const SIGNED_PARAMS = array( 'action', 'app_key', 'data', 'format', 'platform', 'sign_method', 'timestamp', 'version' );

	/**
	 * Builds the string to sign, without the secret at both ends.
	 *
	 * Every signed name is included; a missing one counts as an empty value, as WINIT's demo
	 * and online tool do. The transport always sends all of them with a value.
	 *
	 * @param array<string, string> $params Request parameters; `data` already encoded with encode_data().
	 */
	public static function string_to_sign( array $params ): string {
		$content = '';

		foreach ( self::SIGNED_PARAMS as $name ) {
			$content .= $name . ( $params[ $name ] ?? '' );
		}

		return $content;
	}

	/**
	 * Signs the parameters with one secret.
	 *
	 * @param array<string, string> $params Request parameters; `data` already encoded with encode_data().
	 * @param string                $secret The seller's token (for `sign`) or the app's client_secret (for `client_sign`).
	 */
	public static function sign( array $params, string $secret ): string {
		return strtoupper( md5( $secret . self::string_to_sign( $params ) . $secret ) );
	}

	/**
	 * Encodes the business parameters as WINIT signs them.
	 *
	 * An empty `data` is sent as `{}`, as the troubleshooting page (id/4) asks.
	 *
	 * @param array<int|string, mixed> $data Business parameters.
	 * @throws InvalidArgumentException When the data cannot be encoded as JSON.
	 */
	public static function encode_data( array $data ): string {
		$data = self::canonical( $data );

		if ( array() === $data ) {
			return '{}';
		}

		$json = wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

		if ( ! is_string( $json ) ) {
			throw new InvalidArgumentException( 'The request data could not be encoded as JSON.' );
		}

		return $json;
	}

	/**
	 * Sorts object keys at every level and drops null values. Lists keep their order.
	 *
	 * @param array<int|string, mixed> $value Array to normalise.
	 * @return array<int|string, mixed>
	 */
	private static function canonical( array $value ): array {
		$is_list = array_values( $value ) === $value;
		$clean   = array();

		foreach ( $value as $key => $item ) {
			if ( null === $item ) {
				continue;
			}

			$clean[ $key ] = is_array( $item ) ? self::canonical( $item ) : $item;
		}

		if ( $is_list ) {
			return array_values( $clean );
		}

		ksort( $clean, SORT_STRING );

		return $clean;
	}
}
