<?php
/**
 * Meeting-link validation for the external meeting model (version 1).
 *
 * Tutors create their own Zoom or Google Meet meeting and send the link to the StudyMan
 * administrator, who enters it against a confirmed session. The plugin never calls the
 * Zoom or Google Meet APIs and never asks for or stores any tutor login or credential.
 * Phase 4 adds the session screen and the student-facing release rule; this class holds
 * the shared validator so the same rule is used everywhere.
 *
 * @package StudyMan_Tutoring_Management
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMTM_Meeting_Links {

	const MAX_LENGTH = 500;

	/**
	 * Validate and normalise a meeting link.
	 *
	 * @param string $url Raw input.
	 * @return array { ok:bool, url:string, provider:string, error:string }
	 */
	public static function validate( $url ) {
		$fail = function ( $message ) {
			return array( 'ok' => false, 'url' => '', 'provider' => '', 'error' => $message );
		};
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return $fail( 'Please enter the meeting link.' );
		}
		if ( strlen( $url ) > self::MAX_LENGTH ) {
			return $fail( 'The meeting link is too long.' );
		}
		if ( preg_match( '/[\x00-\x20\x7F]/', $url ) || false !== strpos( $url, '\\' ) ) {
			return $fail( 'The meeting link must not contain spaces, backslashes or control characters.' );
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return $fail( 'That does not look like a web address.' );
		}
		if ( 'https' !== strtolower( $parts['scheme'] ) ) {
			return $fail( 'Only secure https links are accepted.' );
		}
		$after_scheme = substr( $url, strlen( $parts['scheme'] ) + 3 );
		$authority    = preg_split( '/[\/?#]/', (string) $after_scheme, 2 )[0];
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) || false !== strpos( (string) $authority, '@' ) ) {
			return $fail( 'The link must not contain a user name or password.' );
		}
		if ( isset( $parts['port'] ) && 443 !== (int) $parts['port'] ) {
			return $fail( 'The link must not use a custom port.' );
		}
		$host = strtolower( rtrim( $parts['host'], '.' ) );
		$path = isset( $parts['path'] ) ? $parts['path'] : '';
		if ( '' === $path || '/' === $path ) {
			return $fail( 'The link must point to a specific meeting.' );
		}
		$provider = '';
		if ( 'meet.google.com' === $host ) {
			$provider = 'google_meet';
		} elseif ( 'zoom.us' === $host || preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+zoom\.us$/', $host ) ) {
			$provider = 'zoom';
		}
		if ( '' === $provider ) {
			return $fail( 'Only Zoom (zoom.us) and Google Meet (meet.google.com) links are accepted.' );
		}
		$normalised = 'https://' . $host . $path;
		if ( isset( $parts['query'] ) && '' !== $parts['query'] ) {
			$normalised .= '?' . $parts['query'];
		}
		if ( isset( $parts['fragment'] ) && '' !== $parts['fragment'] ) {
			$normalised .= '#' . $parts['fragment'];
		}
		$clean_url = esc_url_raw( $normalised, array( 'https' ) );
		if ( '' === $clean_url || strlen( $clean_url ) > self::MAX_LENGTH ) {
			return $fail( 'The meeting link could not be normalised cleanly.' );
		}
		return array(
			'ok'       => true,
			'url'      => $clean_url,
			'provider' => $provider,
			'error'    => '',
		);
	}
}
