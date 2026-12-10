<?php
/**
 * Registration forms.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Registration;

use Nocturne\Core\Content\Screenings;
use Nocturne\Core\Module;

defined( 'ABSPATH' ) || exit;

/**
 * The public forms, as blocks and shortcodes. They work without JavaScript.
 */
final class Form implements Module {

	/** Blocks and shortcodes, and the form each one shows. */
	private const FORMS = array(
		'register-form' => Repository::SEAT,
		'signup-form'   => Repository::NEWSLETTER,
	);

	/**
	 * Attach hooks.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_forms' ) );
		add_action( 'template_redirect', array( $this, 'prevent_caching' ) );
		add_filter( 'nocturne_reserved_seats', static fn( int $seats, int $id ): int => $seats + Repository::reserved( $id ), 10, 2 );
	}

	/**
	 * Register the blocks and shortcodes.
	 */
	public function register_forms(): void {
		$titles = array(
			'register-form' => __( 'Seat reservation form', 'nocturne-core' ),
			'signup-form'   => __( 'Newsletter sign-up form', 'nocturne-core' ),
		);
		foreach ( self::FORMS as $name => $kind ) {
			register_block_type(
				"nocturne/{$name}",
				array(
					'api_version'     => 3,
					'title'           => $titles[ $name ],
					'icon'            => 'email',
					'category'        => 'nocturne',
					'supports'        => array(
						'autoRegister' => true,
						'html'         => false,
						'multiple'     => false,
					),
					'render_callback' => fn(): string => sprintf( '<div %s>%s</div>', get_block_wrapper_attributes( array( 'class' => 'nct-form-block' ) ), $this->render( $kind ) ),
				)
			);
			add_shortcode( 'nocturne_' . str_replace( '-', '_', $name ), fn(): string => $this->render( $kind ) );
		}
	}

	/**
	 * Keep pages with a form out of shared caches, since nonces expire.
	 */
	public function prevent_caching(): void {
		$content = is_singular() ? get_post_field( 'post_content', get_queried_object_id() ) : '';
		if ( is_front_page() || preg_match( '/nocturne[\/_](?:register|signup)[-_]form|nocturne-theme\/home/', $content ) ) {
			defined( 'DONOTCACHEPAGE' ) || define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Understood by common cache plugins.
			header( 'Cache-Control: private, no-cache, max-age=0' );
		}
	}

	/**
	 * Render a form.
	 *
	 * @param string $kind Form kind.
	 */
	public function render( string $kind ): string {
		$result = FormHandler::result( $kind );
		$id     = 'nct-form-' . $kind;

		if ( $result && $result['ok'] ) {
			// The redirect ends in #id, so the browser focuses this without JavaScript.
			return sprintf(
				'<div class="nct-notice is-success" id="%s" role="status" tabindex="-1"><h2>%s</h2><p>%s</p></div>',
				esc_attr( $id ),
				esc_html__( 'Thank you', 'nocturne-core' ),
				esc_html(
					Repository::NEWSLETTER === $kind
						? __( 'You are on the list. We will write when there is news.', 'nocturne-core' )
						: __( 'If this is a new reservation, a confirmation email is on its way. If you had already reserved this screening, your earlier reservation still stands.', 'nocturne-core' )
				)
			);
		}

		$errors = $result['errors'] ?? array();
		$values = $result['values'] ?? array();
		$query  = wp_unslash( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification -- Read-only prefill.
		if ( ! isset( $values['screening'] ) && is_string( $query['screening'] ?? null ) ) {
			$values['screening'] = (string) absint( $query['screening'] );
		}

		$html  = $this->hidden( $kind, Validator::utm( $query ) );
		$html .= Repository::SEAT === $kind ? $this->seat_fields( $values, $errors ) : $this->field( $kind, 'email', __( 'Email', 'nocturne-core' ), 'email', $values, $errors, array( 'autocomplete' => 'email' ) );
		$html .= $this->consent( $kind, $errors );

		$key = SpamGuard::turnstile_key();
		if ( '' !== $key ) {
			wp_enqueue_script( 'nocturne-turnstile', 'https://challenges.cloudflare.com/turnstile/v0/api.js', array(), null, array( 'strategy' => 'defer' ) ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Cloudflare requires this exact address.
			$html .= sprintf( '<div class="cf-turnstile" data-sitekey="%s" data-theme="dark"></div>', esc_attr( $key ) );
		}

		$html .= sprintf(
			'<button type="submit" class="wp-element-button">%s</button>',
			Repository::SEAT === $kind ? esc_html__( 'Reserve my seats', 'nocturne-core' ) : esc_html__( 'Sign up', 'nocturne-core' )
		);

		return sprintf(
			'<form class="nct-form is-%1$s"%2$s action="%3$s" method="post">%4$s%5$s</form>',
			esc_attr( $kind ),
			$errors ? '' : sprintf( ' id="%s"', esc_attr( $id ) ), 
			// With errors, the summary takes the ID and the focus.
			esc_url( admin_url( 'admin-post.php' ) ),
			$this->summary( $kind, $errors ),
			$html
		);
	}

	/**
	 * Hidden fields, including the trap for bots.
	 *
	 * @param string                $kind Form kind.
	 * @param array<string, string> $utm  Campaign parameters.
	 */
	private function hidden( string $kind, array $utm ): string {
		$fields = array(
			'action'              => FormHandler::ACTION,
			'kind'                => $kind,
			'page'                => (string) get_queried_object_id(),
			FormHandler::NONCE    => wp_create_nonce( FormHandler::ACTION ),
			SpamGuard::TIME_TOKEN => SpamGuard::time_token(),
		) + $utm;

		$html = '';
		foreach ( $fields as $name => $value ) {
			$html .= sprintf( '<input type="hidden" name="%s" value="%s">', esc_attr( $name ), esc_attr( $value ) );
		}
		return $html . sprintf(
			'<div class="nct-trap" aria-hidden="true"><label>%s<input type="text" name="%s" tabindex="-1" autocomplete="off"></label></div>',
			esc_html__( 'Leave this empty', 'nocturne-core' ),
			esc_attr( SpamGuard::HONEYPOT )
		);
	}

	/**
	 * Fields of the seat form.
	 *
	 * @param array<string, string> $values Values to show.
	 * @param array<string, string> $errors Errors.
	 */
	private function seat_fields( array $values, array $errors ): string {
		$kind       = Repository::SEAT;
		$screenings = array( '' => __( 'Choose a screening', 'nocturne-core' ) );
		foreach ( Screenings::find( array( 'upcoming' => true ) ) as $post ) {
			if ( Screenings::is_bookable( $post->ID ) ) {
				/* translators: 1: date and time, 2: screening name, 3: venue. */
				$screenings[ $post->ID ] = sprintf( __( '%1$s: %2$s, %3$s', 'nocturne-core' ), wp_date( 'D j M, H:i', Screenings::starts_at( $post->ID )->getTimestamp() ), html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ), get_post_meta( $post->ID, 'nct_venue', true ) );
			}
		}
		$seats = array_combine( range( 1, Validator::MAX_SEATS ), array_map( 'strval', range( 1, Validator::MAX_SEATS ) ) );

		return $this->select( $kind, 'screening', __( 'Screening', 'nocturne-core' ), $screenings, $values, $errors )
			. $this->select( $kind, 'seats', __( 'Number of seats', 'nocturne-core' ), $seats, $values, $errors )
			. $this->field(
				$kind,
				'name',
				__( 'Name', 'nocturne-core' ),
				'text',
				$values,
				$errors,
				array(
					'autocomplete' => 'name',
					'maxlength'    => '120',
				) 
			)
			. $this->field(
				$kind,
				'email',
				__( 'Email', 'nocturne-core' ),
				'email',
				$values,
				$errors,
				array(
					'autocomplete' => 'email',
					'maxlength'    => '190',
				) 
			)
			. $this->field(
				$kind,
				'phone',
				__( 'Phone (optional)', 'nocturne-core' ),
				'tel',
				$values,
				$errors,
				array(
					'autocomplete' => 'tel',
					'maxlength'    => '20',
				),
				false 
			);
	}

	/**
	 * Error summary. The redirect's #fragment focuses it.
	 *
	 * @param string                $kind   Form kind.
	 * @param array<string, string> $errors Errors.
	 */
	private function summary( string $kind, array $errors ): string {
		if ( ! $errors ) {
			return '';
		}
		// Same order as the form.
		$errors = array_merge( array_intersect_key( array_flip( array( 'form', 'screening', 'seats', 'name', 'email', 'phone', 'consent' ) ), $errors ), $errors );
		$items  = '';
		foreach ( $errors as $field => $message ) {
			$items .= 'form' === $field
				? '<li>' . esc_html( $message ) . '</li>'
				: sprintf( '<li><a href="#%s">%s</a></li>', esc_attr( "nct-{$kind}-{$field}" ), esc_html( $message ) );
		}
		return sprintf(
			'<div class="nct-notice is-error" id="%s" role="alert" tabindex="-1"><h2>%s</h2><ul>%s</ul></div>',
			esc_attr( 'nct-form-' . $kind ),
			esc_html__( 'Please check the form', 'nocturne-core' ),
			$items
		);
	}

	/**
	 * Attributes that tie a control to its error message.
	 *
	 * @param string                $id     Control ID.
	 * @param string                $name   Field name.
	 * @param array<string, string> $errors Errors.
	 */
	private function error_attributes( string $id, string $name, array $errors ): string {
		return isset( $errors[ $name ] ) ? sprintf( ' aria-invalid="true" aria-describedby="%s-error"', esc_attr( $id ) ) : '';
	}

	/**
	 * Error message for a control.
	 *
	 * @param string                $id     Control ID.
	 * @param string                $name   Field name.
	 * @param array<string, string> $errors Errors.
	 */
	private function error( string $id, string $name, array $errors ): string {
		return isset( $errors[ $name ] ) ? sprintf( '<p class="nct-error" id="%s-error">%s</p>', esc_attr( $id ), esc_html( $errors[ $name ] ) ) : '';
	}

	/**
	 * A labelled input.
	 *
	 * @param string                $kind     Form kind.
	 * @param string                $name     Field name.
	 * @param string                $label    Label.
	 * @param string                $type     Input type.
	 * @param array<string, string> $values   Values.
	 * @param array<string, string> $errors   Errors.
	 * @param array<string, string> $extra    Extra attributes.
	 * @param bool                  $required Whether it is required.
	 */
	private function field( string $kind, string $name, string $label, string $type, array $values, array $errors, array $extra = array(), bool $required = true ): string {
		$id         = "nct-{$kind}-{$name}";
		$attributes = '';
		foreach ( $extra as $key => $value ) {
			$attributes .= sprintf( ' %s="%s"', esc_attr( $key ), esc_attr( $value ) );
		}
		return sprintf(
			'<div class="nct-field"><label for="%1$s">%2$s</label>%3$s<input id="%1$s" type="%4$s" name="%5$s" value="%6$s"%7$s%8$s%9$s></div>',
			esc_attr( $id ),
			esc_html( $label ),
			$this->error( $id, $name, $errors ),
			esc_attr( $type ),
			esc_attr( $name ),
			esc_attr( $values[ $name ] ?? '' ),
			$required ? ' required' : '',
			$attributes,
			$this->error_attributes( $id, $name, $errors )
		);
	}

	/**
	 * A labelled menu.
	 *
	 * @param string                    $kind    Form kind.
	 * @param string                    $name    Field name.
	 * @param string                    $label   Label.
	 * @param array<int|string, string> $options Options.
	 * @param array<string, string>     $values  Values.
	 * @param array<string, string>     $errors  Errors.
	 */
	private function select( string $kind, string $name, string $label, array $options, array $values, array $errors ): string {
		$id   = "nct-{$kind}-{$name}";
		$html = '';
		foreach ( $options as $value => $text ) {
			$html .= sprintf( '<option value="%s"%s>%s</option>', esc_attr( (string) $value ), selected( $values[ $name ] ?? '', (string) $value, false ), esc_html( $text ) );
		}
		return sprintf(
			'<div class="nct-field"><label for="%1$s">%2$s</label>%3$s<select id="%1$s" name="%4$s" required%5$s>%6$s</select></div>',
			esc_attr( $id ),
			esc_html( $label ),
			$this->error( $id, $name, $errors ),
			esc_attr( $name ),
			$this->error_attributes( $id, $name, $errors ),
			$html
		);
	}

	/**
	 * Consent checkbox. Never ticked in advance.
	 *
	 * @param string                $kind   Form kind.
	 * @param array<string, string> $errors Errors.
	 */
	private function consent( string $kind, array $errors ): string {
		$id   = "nct-{$kind}-consent";
		$text = Repository::SEAT === $kind
			? __( 'I agree that Nocturne may use these details to manage my reservation.', 'nocturne-core' )
			: __( 'I agree that Nocturne may email me festival news.', 'nocturne-core' );
		return sprintf(
			'<div class="nct-field nct-consent">%1$s<input id="%2$s" type="checkbox" name="consent" value="1" required%3$s><label for="%2$s">%4$s</label> <a href="%5$s">%6$s</a></div>',
			$this->error( $id, 'consent', $errors ),
			esc_attr( $id ),
			$this->error_attributes( $id, 'consent', $errors ),
			esc_html( $text ),
			esc_url( (string) ( get_privacy_policy_url() ?: home_url( '/privacy-policy/' ) ) ), // phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- Empty string fallback.
			esc_html__( 'Read the privacy policy', 'nocturne-core' )
		);
	}
}
