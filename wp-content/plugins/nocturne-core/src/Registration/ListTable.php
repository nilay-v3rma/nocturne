<?php
/**
 * Registrations table.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Registration;

use Nocturne\Core\Content\ContentTypes;
use Nocturne\Core\Crm\Dispatcher;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( \WP_List_Table::class ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * The table on the Registrations screen.
 */
final class ListTable extends \WP_List_Table {

	private const PER_PAGE = 25;

	/**
	 * Set up the table.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'registration',
				'plural'   => 'registrations',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Column headings.
	 *
	 * @return array<string, string>
	 */
	public function get_columns(): array {
		return array(
			'name'       => __( 'Name', 'nocturne-core' ),
			'email'      => __( 'Email', 'nocturne-core' ),
			'phone'      => __( 'Phone', 'nocturne-core' ),
			'screening'  => __( 'Screening', 'nocturne-core' ),
			'seats'      => __( 'Seats', 'nocturne-core' ),
			'created_at' => __( 'Received', 'nocturne-core' ),
			'status'     => __( 'CRM', 'nocturne-core' ),
		);
	}

	/**
	 * Load the rows.
	 */
	public function prepare_items(): void {
		$page                        = $this->get_pagenum();
		list( $this->items, $total ) = Repository::search( Admin::filters(), self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE );
		$this->_column_headers       = array( $this->get_columns(), array(), array(), 'name' );
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => self::PER_PAGE,
			)
		);
	}

	/**
	 * Message when there is nothing to show.
	 */
	public function no_items(): void {
		esc_html_e( 'No registrations found.', 'nocturne-core' );
	}

	/**
	 * Filter menus.
	 *
	 * @param string $which Top or bottom.
	 */
	protected function extra_tablenav( $which ): void {
		if ( 'top' !== $which ) {
			return;
		}
		$filters    = Admin::filters();
		$screenings = array( '' => __( 'All screenings', 'nocturne-core' ) );
		foreach ( get_posts(
			array(
				'post_type'   => ContentTypes::SCREENING,
				'numberposts' => 100,
				'post_status' => array( 'publish', 'draft', 'private' ),
			)
		) as $post ) {
			$screenings[ $post->ID ] = html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' );
		}

		echo '<div class="alignleft actions">';
		$this->menu( 'screening', __( 'Screening', 'nocturne-core' ), $screenings, (string) ( $filters['screening'] ? $filters['screening'] : '' ) );
		$this->menu(
			'kind',
			__( 'Type', 'nocturne-core' ),
			array(
				''                     => __( 'All types', 'nocturne-core' ),
				Repository::SEAT       => __( 'Seats', 'nocturne-core' ),
				Repository::NEWSLETTER => __( 'Newsletter', 'nocturne-core' ),
			),
			$filters['kind']
		);
		$this->menu( 'crm', __( 'CRM status', 'nocturne-core' ), array( '' => __( 'Any CRM status', 'nocturne-core' ) ) + self::statuses(), $filters['status'] );
		submit_button( __( 'Filter', 'nocturne-core' ), '', '', false );
		echo '</div>';
	}

	/**
	 * Status labels.
	 *
	 * @return array<string, string>
	 */
	private static function statuses(): array {
		return array(
			Dispatcher::PENDING => __( 'Waiting', 'nocturne-core' ),
			Dispatcher::SENDING => __( 'Sending', 'nocturne-core' ),
			Dispatcher::SENT    => __( 'Delivered', 'nocturne-core' ),
			Dispatcher::DEAD    => __( 'Failed', 'nocturne-core' ),
		);
	}

	/**
	 * Print a filter menu.
	 *
	 * @param string                    $name    Name.
	 * @param string                    $label   Label.
	 * @param array<int|string, string> $options Options.
	 * @param string                    $current Selected value.
	 */
	private function menu( string $name, string $label, array $options, string $current ): void {
		printf( '<label class="screen-reader-text" for="nct-%1$s">%2$s</label><select name="%1$s" id="nct-%1$s">', esc_attr( $name ), esc_html( $label ) );
		foreach ( $options as $value => $text ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( (string) $value ), selected( $current, (string) $value, false ), esc_html( $text ) );
		}
		echo '</select>';
	}

	/**
	 * Name column, with row actions.
	 *
	 * @param object $row Row.
	 */
	public function column_name( $row ): string {
		$link    = static fn( string $action ): string => wp_nonce_url( admin_url( "admin-post.php?action=nocturne_{$action}&id={$row->id}" ), "nocturne_{$action}_{$row->id}" );
		$actions = array();
		if ( Dispatcher::DEAD === $row->status ) {
			$actions['retry'] = sprintf( '<a href="%s">%s</a>', esc_url( $link( 'retry' ) ), esc_html__( 'Send again', 'nocturne-core' ) );
		}
		if ( current_user_can( Admin::DELETE_CAP ) ) {
			$actions['delete'] = sprintf( '<a href="%s">%s</a>', esc_url( $link( 'delete' ) ), esc_html__( 'Delete permanently', 'nocturne-core' ) );
		}
		$name = Repository::NEWSLETTER === $row->kind ? __( 'Newsletter sign-up', 'nocturne-core' ) : $row->name;
		return '<strong>' . esc_html( $name ) . '</strong>' . $this->row_actions( $actions );
	}

	/**
	 * CRM status column.
	 *
	 * @param object $row Row.
	 */
	public function column_status( $row ): string {
		$html = esc_html( self::statuses()[ (string) $row->status ] ?? '' );
		return '' === (string) $row->last_error ? $html : $html . '<br><small>' . esc_html( $row->last_error ) . '</small>';
	}

	/**
	 * Every other column.
	 *
	 * @param object $row    Row.
	 * @param string $column Column key.
	 */
	protected function column_default( $row, $column ): string {
		return match ( $column ) {
			'email'      => esc_html( $row->email ),
			'phone'      => esc_html( $row->phone ),
			'seats'      => $row->seats ? esc_html( $row->seats ) : '',
			'screening'  => $row->screening_id ? esc_html( html_entity_decode( get_the_title( (int) $row->screening_id ), ENT_QUOTES, 'UTF-8' ) ) : '',
			'created_at' => esc_html( (string) wp_date( 'j M Y, H:i', (int) strtotime( $row->created_at . ' UTC' ) ) ),
			default      => '',
		};
	}
}
