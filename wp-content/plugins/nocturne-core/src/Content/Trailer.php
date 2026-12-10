<?php
/**
 * Trailer links.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Content;

defined( 'ABSPATH' ) || exit;

/**
 * Turns trailer links into privacy-friendly embed addresses.
 */
final class Trailer {

	/**
	 * Embed address for a trailer link, or an empty string if it is not recognised.
	 *
	 * The address is rebuilt from the video ID, so nothing else in the link is trusted.
	 *
	 * @param string $url Trailer link.
	 */
	public static function embed_url( string $url ): string {
		$url = Sanitizer::trailer( $url );
		if ( preg_match( '#^https://(?:www\.)?(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:[^\#]*&)?v=|embed/|shorts/)|youtu\.be/)([\w-]{11})(?![\w-])#i', $url, $match ) ) {
			return "https://www.youtube-nocookie.com/embed/{$match[1]}";
		}
		if ( preg_match( '#^https://(?:vimeo\.com/|player\.vimeo\.com/video/)(\d+)(?!\d)#i', $url, $match ) ) {
			return "https://player.vimeo.com/video/{$match[1]}?dnt=1";
		}
		return '';
	}
}
