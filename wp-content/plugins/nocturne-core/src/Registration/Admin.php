<?php
/**
 * Registrations admin screen.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Registration;

use Nocturne\Core\Crm\Dispatcher;
use Nocturne\Core\Module;
use Nocturne\Core\Security\AuditLog;
use Nocturne\Core\Security\Roles;

defined( 'ABSPATH' ) || exit;

/**
 * Lists, exports, retries and deletes registrations.
 */
final class Admin implements Module {

	public const PAGE = 'nocturne-registrations';

	/** Capability needed to delete. Viewing needs only Roles::VIEW_REGISTRATION. */
	public const DELETE_CAP = 'manage_options';

	/**
	 * Attach hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_nocturne_export', array( $this, 'export' ) );
		add_action( 'admin_post_nocturne_retry', array( $this, 'retry' ) );
		add_action( 'admin_post_nocturne_delete', array( $this, 'delete' ) );
	}

	/**
	 * Add the menu item.
	 */
	public function menu(): void {
		add_menu_page(
			__( 'Registrations', 'nocturne-core' ),
			__( 'Registrations', 'nocturne-core' ),
			Roles::VIEW_REGISTRATION,
			self::PAGE,
			array( $this, 'screen' ),
			'dashicons-tickets-alt',
			24
		);
	}

	/**
	 * Filters chosen in the URL.
	 *
	 * @return array{screening: int, status: string, kind: string, email: string}
	 */
	public static function filters(): array {
		// phpcs:disable WordPress.Security.NonceVerification -- Read-only filters.
		$get = static fn( string $key ): string => isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
		// phpcs:enable
		return array(
			'screening' => absint( $get( 'screening' ) ),
			'status'    => in_array( $get( 'crm' ), array( 'pending', 'sending', 'sent', 'dead' ), true ) ? $get( 'crm' ) : '',
			'kind'      => in_array( $get( 'kind' ), array( Repository::SEAT, Repository::NEWSLETTER ), true ) ? $get( 'kind' ) : '',
			'email'     => sanitize_email( $get( 's' ) ),
		);
	}

	/**
	 * Print the screen.
	 */
	public function screen(): void {
		if ( ! current_user_can( Roles::VIEW_REGISTRATION ) ) {
			wp_die( esc_html__( 'You are not allowed to view registrations.', 'nocturne-core' ), '', array( 'response' => 403 ) );
		}

		$table  = new ListTable();
		$counts = Dispatcher::counts();
		$table->prepare_items();

		$export = wp_nonce_url( add_query_arg( array( 'action' => 'nocturne_export' ) + array_filter( $this->url_filters() ), admin_url( 'admin-post.php' ) ), 'nocturne_export' );

		echo '<div class="wrap"><h1 class="wp-heading-inline">' . esc_html__( 'Registrations', 'nocturne-core' ) . '</h1> ';
		printf( '<a class="page-title-action" href="%s">%s</a><hr class="wp-header-end">', esc_url( $export ), esc_html__( 'Export to CSV', 'nocturne-core' ) );

		if ( ! empty( $counts[ Dispatcher::DEAD ] ) ) {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				/* translators: %d: number of registrations. */
				esc_html( sprintf( _n( '%d registration could not be sent to the CRM. Use "Send again" below once the CRM is working.', '%d registrations could not be sent to the CRM. Use "Send again" below once the CRM is working.', $counts[ Dispatcher::DEAD ], 'nocturne-core' ), $counts[ Dispatcher::DEAD ] ) )
			);
		}

		printf( '<form method="get"><input type="hidden" name="page" value="%s">', esc_attr( self::PAGE ) );
		$table->search_box( __( 'Find email address', 'nocturne-core' ), 'nct-email' );
		$table->display();
		echo '</form></div>';
	}

	/**
	 * Current filters, using URL names.
	 *
	 * @return array<string, int|string>
	 */
	private function url_filters(): array {
		$filters = self::filters();
		return array(
			'screening' => $filters['screening'],
			'crm'       => $filters['status'],
			'kind'      => $filters['kind'],
			's'         => $filters['email'],
		);
	}

	/**
	 * Download the registrations that match the current filters.
	 */
	public function export(): void {
		$this->authorise( Roles::VIEW_REGISTRATION, 'nocturne_export' );

		list( , $total ) = Repository::search( self::filters(), 1 );
		AuditLog::record( 'registrations_exported', "{$total} rows" );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="nocturne-registrations-' . gmdate( 'Y-m-d' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Streams to the browser.
		Csv::row( $out, array( 'Date (UTC)', 'Type', 'Name', 'Email', 'Phone', 'Screening', 'Seats', 'Campaign', 'Consent (UTC)', 'Policy version', 'CRM status' ) );
		for ( $offset = 0; $offset < $total; $offset += 500 ) {
			list( $rows ) = Repository::search( self::filters(), 500, $offset );
			foreach ( $rows as $row ) {
				Csv::row(
					$out,
					array(
						$row->created_at,
						$row->kind,
						$row->name,
						$row->email,
						$row->phone,
						$row->screening_id ? html_entity_decode( get_the_title( (int) $row->screening_id ), ENT_QUOTES, 'UTF-8' ) : '',
						(int) $row->seats,
						$row->utm,
						$row->consent_at,
						$row->policy_version,
						(string) $row->status,
					)
				);
			}
		}//end for
		exit;
	}

	/**
	 * Queue a failed delivery again.
	 */
	public function retry(): void {
		$id = $this->id();
		$this->authorise( Roles::VIEW_REGISTRATION, "nocturne_retry_{$id}" );
		Dispatcher::retry( $id );
		AuditLog::record( 'crm_retry', "registration {$id}" );
		$this->back();
	}

	/**
	 * Delete a registration.
	 */
	public function delete(): void {
		$id = $this->id();
		$this->authorise( self::DELETE_CAP, "nocturne_delete_{$id}" );
		Repository::delete( array( $id ) );
		AuditLog::record( 'registration_deleted', "registration {$id}" );
		$this->back();
	}

	/**
	 * Registration ID in the URL.
	 */
	private function id(): int {
		return isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- Checked by authorise().
	}

	/**
	 * Stop unless the user has permission and the link is genuine.
	 *
	 * @param string $cap    Capability.
	 * @param string $action Nonce action.
	 */
	private function authorise( string $cap, string $action ): void {
		if ( ! current_user_can( $cap ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'nocturne-core' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * Return to the list.
	 */
	private function back(): void {
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
		exit;
	}
}
