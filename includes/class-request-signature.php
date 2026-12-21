<?php
/**
 * Verification of the fixed Sheepname HTTP Message Signature profile.
 *
 * @package SheepnameCDN
 */

namespace Sheepname\CDN;

defined( 'ABSPATH' ) || exit;

final class Request_Signature {
	public static function supports_ml_dsa(): bool {
		return PHP_VERSION_ID >= 80400 && function_exists( 'openssl_verify' )
			&& function_exists( 'openssl_pkey_get_public' ) && OPENSSL_VERSION_NUMBER >= 0x30500000;
	}

	private const COMPONENTS = '("@method" "@authority" "@path" "@query" "x-real-ip" "x-forwarded-proto" "x-sheepname-ip-classification")';
	private const PARAMS     = ';created=([0-9]{10});expires=([0-9]{10});nonce="([A-Za-z0-9_-]{22})";keyid="([A-Za-z0-9_-]{43})";alg="(ml-dsa-44|ed25519)";tag="sheepname-origin"';

	/**
	 * The CDN prepends exactly one sheepname member to both dictionaries.
	 * Require the entire profile even if the request has other signatures.
	 */
	public static function verify( array $server, int $now ): string {
		if ( ! isset( $server['HTTP_SIGNATURE_INPUT'] ) && ! isset( $server['HTTP_SIGNATURE'] ) ) {
			return 'missing';
		}
		$input  = $server['HTTP_SIGNATURE_INPUT'] ?? '';
		$value  = $server['HTTP_SIGNATURE'] ?? '';
		$label  = '/(?:\A|,)[ \t]*sheepname(?=[ \t=;,]|\z)/i';
		$inputs = preg_match_all( $label, $input );
		$values = preg_match_all( $label, $value );
		// A different HTTP signature may coexist with the CDN profile.
		if ( 0 === $inputs && 0 === $values && false === strpos( $input, 'sheepname-origin' )
			&& preg_match( '/\A([a-z*][a-z0-9_.*-]*)=\(/', $input, $other )
			&& 0 === strpos( $value, $other[1] . '=:' ) ) {
			return 'missing';
		}
		$pattern = '/\Asheepname=' . preg_quote( self::COMPONENTS, '/' ) . self::PARAMS . '(?=,|\z)/';
		if ( 1 !== $inputs || 1 !== $values || ! preg_match( $pattern, $input, $parts )
			|| ! preg_match( '/\Asheepname=:([A-Za-z0-9+\/]{86,3227}={0,2}):(?=,|\z)/', $value, $encoded ) ) {
			return 'invalid';
		}
		list( $member, $created, $expires, $nonce, $kid, $algorithm ) = $parts;
		if ( (int) $created + 60 !== (int) $expires || (int) $created > $now + 5 ) {
			return 'invalid';
		}
		if ( (int) $expires <= $now ) {
			return 'expired';
		}

		$signature = base64_decode( $encoded[1], true );
		$length    = 'ed25519' === $algorithm ? 64 : 2420;
		if ( false === $signature || strlen( $signature ) !== $length || base64_encode( $signature ) !== $encoded[1] ) {
			return 'invalid';
		}
		$message = self::message( $server, substr( $member, strlen( 'sheepname=' ) ) );
		if ( null === $message ) {
			return 'invalid';
		}
		$key = Signing_Keys::find( $kid, $now );
		if ( null === $key ) {
			return 'unavailable';
		}
		$result = self::check( $algorithm, $key, $message, $signature );
		if ( 'valid' !== $result ) {
			return $result;
		}
		return self::claim( $kid, $nonce, (int) $expires, $now ) ? 'valid' : 'rejected';
	}

	private static function message( array $server, string $params ): ?string {
		$host = strtolower( $server['HTTP_HOST'] ?? '' );
		$uri  = $server['REQUEST_URI'] ?? '';
		if ( '' === $host || Proof::hostname() !== $host || '/' !== substr( $uri, 0, 1 ) ) {
			return null;
		}
		// The CDN sets both headers to the same IP. Apache can consume
		// X-Forwarded-For, but any remaining value must match the signed IP.
		$ip = $server['HTTP_X_REAL_IP'] ?? '';
		if ( isset( $server['HTTP_X_FORWARDED_FOR'] ) && $server['HTTP_X_FORWARDED_FOR'] !== $ip ) {
			return null;
		}
		$target = explode( '?', $uri, 2 );
		$fields = array(
			'@method'                      => $server['REQUEST_METHOD'] ?? '',
			'@authority'                   => $host,
			'@path'                        => $target[0],
			'@query'                       => '?' . ( $target[1] ?? '' ),
			'x-real-ip'                    => $ip,
			'x-forwarded-proto'            => $server['HTTP_X_FORWARDED_PROTO'] ?? '',
			'x-sheepname-ip-classification' => $server['HTTP_X_SHEEPNAME_IP_CLASSIFICATION'] ?? '',
			'@signature-params'            => $params,
		);
		$lines = array();
		foreach ( $fields as $name => $value ) {
			if ( ! is_string( $value ) || '' === $value || preg_match( '/[^\x20-\x7e]/', $value ) ) {
				return null;
			}
			$lines[] = '"' . $name . '": ' . $value;
		}
		return implode( "\n", $lines );
	}

	private static function check( string $algorithm, array $key, string $message, string $signature ): string {
		$pq = 'ml-dsa-44' === $algorithm;
		if ( $pq ) {
			if ( 'AKP' !== ( $key['kty'] ?? null ) || 'ML-DSA-44' !== ( $key['alg'] ?? null ) ) {
				return 'invalid';
			}
			$public = $key['pub'] ?? '';
		} else {
			if ( 'OKP' !== ( $key['kty'] ?? null ) || 'Ed25519' !== ( $key['crv'] ?? null ) || 'Ed25519' !== ( $key['alg'] ?? null ) ) {
				return 'invalid';
			}
			$public = $key['x'] ?? '';
		}
		if ( ! is_string( $public ) ) {
			return 'invalid';
		}
		$raw = base64_decode( strtr( $public, '-_', '+/' ), true );
		if ( false === $raw || strlen( $raw ) !== ( $pq ? 1312 : 32 ) ) {
			return 'invalid';
		}

		// DER SubjectPublicKeyInfo prefixes for ML-DSA-44 (RFC 9881) and Ed25519.
		$der = hex2bin( $pq ? '30820532300b06096086480165030403110382052100' : '302a300506032b6570032100' ) . $raw;
		if ( rtrim( strtr( base64_encode( hash( 'sha256', $der, true ) ), '+/', '-_' ), '=' ) !== $key['kid'] ) {
			return 'invalid';
		}
		if ( ! $pq ) {
			if ( ! function_exists( 'sodium_crypto_sign_verify_detached' ) ) {
				return 'sodium_unavailable';
			}
			return sodium_crypto_sign_verify_detached( $signature, $message, $raw ) ? 'valid' : 'invalid';
		}
		if ( ! self::supports_ml_dsa() ) {
			return 'unsupported';
		}
		$pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split( base64_encode( $der ), 64, "\n" ) . "-----END PUBLIC KEY-----\n";
		$pub = openssl_pkey_get_public( $pem );
		if ( false === $pub ) {
			return 'unsupported';
		}
		return 1 === openssl_verify( $message, $signature, $pub, 0 ) ? 'valid' : 'invalid';
	}

	/**
	 * Atomic across PHP workers. Keep consumed nonces out of autoload and
	 * prune expired records in bounded batches using the option_name index.
	 */
	private static function claim( string $kid, string $nonce, int $expires, int $now ): bool {
		global $wpdb;
		$prefix = 'sheepname_used_';
		$name   = $prefix . $expires . '_' . hash( 'sha256', $kid . $nonce );
		$added  = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '1', 'no')",
				$name
			)
		);
		if ( 1 !== $added ) {
			return false;
		}
		if ( 1 === wp_rand( 1, 64 ) ) {
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name < %s LIMIT 256",
					$wpdb->esc_like( $prefix ) . '%',
					$prefix . $now
				)
			);
		}
		return true;
	}
}
