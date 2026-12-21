<?php
/**
 * Public verification keys from the Sheepname WAF.
 *
 * @package SheepnameCDN
 */

namespace Sheepname\CDN;

defined( 'ABSPATH' ) || exit;

final class Signing_Keys {
	private const URL      = 'https://waf.sheepname.com/security/public_keys.json';
	private const CACHE    = 'sheepname_signing_keys';
	private const COOLDOWN = 'sheepname_signing_refresh';

	/**
	 * Refresh on use after twelve hours or on a new key ID. The hard limit
	 * also applies during an outage. A failed refresh never extends it.
	 */
	public static function find( string $id, int $now ): ?array {
		$cached = get_transient( self::CACHE );
		if ( ! is_array( $cached ) || $cached['time'] + 86400 <= $now ) {
			$cached = array( 'keys' => array(), 'time' => 0, 'etag' => '' );
		}
		if ( ( ! isset( $cached['keys'][ $id ] ) || $cached['time'] + 43200 <= $now )
			&& ! get_transient( self::COOLDOWN ) ) {
			set_transient( self::COOLDOWN, 1, 60 );
			$updated = self::refresh( $cached, $now );
			if ( null !== $updated ) {
				$cached = $updated;
				set_transient( self::CACHE, $cached, 86400 );
			}
		}
		return $cached['keys'][ $id ] ?? null;
	}

	private static function refresh( array $cached, int $now ): ?array {
		$headers = array( 'Cache-Control' => 'no-cache' );
		if ( '' !== $cached['etag'] ) {
			$headers['If-None-Match'] = $cached['etag'];
		}
		$response = wp_remote_get(
			self::URL,
			array(
				'headers'             => $headers,
				'user-agent'          => 'Sheepname-CDN/' . VERSION,
				'timeout'             => 3,
				'redirection'         => 0,
				'sslverify'           => true,
				'limit_response_size' => 65536,
			)
		);
		if ( is_wp_error( $response ) ) {
			return null;
		}
		$status = wp_remote_retrieve_response_code( $response );
		if ( 304 === $status && '' !== $cached['etag'] ) {
			$cached['time'] = $now;
			return $cached;
		}
		if ( 200 !== $status ) {
			return null;
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data['keys'] ?? null ) ) {
			return null;
		}
		$keys = array();
		foreach ( $data['keys'] as $key ) {
			$id = $key['kid'] ?? null;
			if ( ! is_string( $id ) || ! preg_match( '/\A[A-Za-z0-9_-]{43}\z/', $id ) || isset( $keys[ $id ] )
				|| 'sig' !== ( $key['use'] ?? null ) ) {
				return null;
			}
			$keys[ $id ] = $key;
		}
		return array(
			'keys' => $keys,
			'time' => $now,
			'etag' => (string) wp_remote_retrieve_header( $response, 'etag' ),
		);
	}
}
