<?php
/**
 * Sheepname service client.
 *
 * @package SheepnameCDN
 */

namespace Sheepname\CDN;

defined( 'ABSPATH' ) || exit;

/**
 * Only a local, authorized toolbar action can initiate a purge.
 */
final class Client {
	private const API = 'https://api.sheepname.com/v1/cdn/purge/';

	/**
	 * Request and verify the proof for this site.
	 *
	 * @return true|\WP_Error
	 */
	public static function purge() {
		$host = Proof::hostname();
		if ( '' === $host ) {
			return new \WP_Error( 'invalid_host', __( 'Check the hostname in the WordPress Site Address setting.', 'sheepname' ), 400 );
		}

		$data = self::post(
			'challenge',
			array(
				'hostname'     => $host,
				'verification' => Proof::TYPE,
			),
			200
		);
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		return Proof::publish(
			$host,
			$data,
			static function ( string $challenge ) use ( $host ) {
				$result = self::post( 'verify', array( 'challenge' => $challenge ), 202 );
				if ( is_wp_error( $result ) ) {
					return $result;
				}
				if ( 'queued' !== ( $result['status'] ?? null ) || $host !== ( $result['hostname'] ?? null ) ) {
					return self::unavailable();
				}
				return true;
			}
		);
	}

	/**
	 * Exchange JSON with one of the two fixed endpoints, without forwarding cookies or following redirects.
	 *
	 * @param string $endpoint API operation.
	 * @param array  $request  Request body.
	 * @param int    $expected Required HTTP success status.
	 * @return array|\WP_Error
	 */
	private static function post( string $endpoint, array $request, int $expected ) {
		$response = wp_remote_post(
			self::API . $endpoint,
			array(
				'body'                => wp_json_encode( $request ),
				'headers'             => array( 'Content-Type' => 'application/json' ),
				'user-agent'          => 'Sheepname-CDN/' . VERSION,
				'timeout'             => 10,
				'redirection'         => 0,
				'limit_response_size' => 4096,
			)
		);
		if ( is_wp_error( $response ) ) {
			return self::unavailable();
		}
		$status = wp_remote_retrieve_response_code( $response );
		if ( $expected === $status ) {
			$data = json_decode( wp_remote_retrieve_body( $response ), true );
			return is_array( $data ) ? $data : self::unavailable();
		}

		switch ( $status ) {
			case 429:
				$seconds = absint( wp_remote_retrieve_header( $response, 'retry-after' ) );
				if ( $seconds ) {
					/* translators: %d is the number of seconds before the next request is allowed. */
					$message = sprintf( _n( 'Try again in %d second.', 'Try again in %d seconds.', $seconds, 'sheepname' ), $seconds );
				} else {
					$message = __( 'Too many requests. Try again later.', 'sheepname' );
				}
				return new \WP_Error( 'rate_limited', $message, 429 );
			case 404:
				return new \WP_Error( 'inactive', __( 'Check that Sheepname CDN is active for this hostname.', 'sheepname' ), 404 );
			case 403:
				return new \WP_Error( 'verification_failed', __( 'Sheepname could not verify this site. Check that /wp-admin/admin-ajax.php accepts public HTTPS requests without redirects.', 'sheepname' ), 403 );
			case 409:
			case 410:
				return new \WP_Error( 'expired', __( 'This challenge is no longer valid. Request a new purge.', 'sheepname' ), $status );
			default:
				return self::unavailable();
		}
	}

	/**
	 * Do not expose transport errors or upstream response bodies to the browser.
	 */
	private static function unavailable(): \WP_Error {
		return new \WP_Error( 'unavailable', __( 'Sheepname could not confirm the purge request. Try again later.', 'sheepname' ), 502 );
	}
}
