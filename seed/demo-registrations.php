<?php
/**
 * Optional: adds five invented registrations, for demonstrations and screenshots.
 * Run: docker compose run --rm cli eval-file /seed/demo-registrations.php
 *
 * @package Nocturne
 */

defined( 'WP_CLI' ) || exit;

use Nocturne\Core\Registration\Repository;

$screenings = get_posts( array( 'post_type' => 'nct_screening', 'numberposts' => 3, 'orderby' => 'ID', 'order' => 'ASC' ) );
$people     = array( 'Asha Verlind', 'Tomas Okere', 'Lena Quist', 'Ravi Solberg', 'Mina Duarte' );
foreach ( $people as $i => $name ) {
	$screening = $screenings[ $i % count( $screenings ) ];
	list( $result ) = Repository::save(
		array(
			'kind'           => Repository::SEAT,
			'screening_id'   => $screening->ID,
			'name'           => $name,
			'email'          => 'demo-' . ( $i + 1 ) . '@example.com',
			'phone'          => '',
			'seats'          => 1 + $i % 4,
			'policy_version' => Nocturne\Core\Registration\FormHandler::POLICY_VERSION,
			'utm'            => array(),
		),
		(int) get_post_meta( $screening->ID, 'nct_capacity', true )
	);
	WP_CLI::log( "{$name}: {$result}" );
}
