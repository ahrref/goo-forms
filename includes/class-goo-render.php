<?php
/**
 * Front end: shortcode [goo_form id="1"], the editor block, and the form markup.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rendering.
 */
class Goo_Render {

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_shortcode( 'goo_form', array( __CLASS__, 'shortcode' ) );
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Assets and block.
	 */
	public static function register(): void {
		wp_register_style( 'goo-forms', GOO_FORMS_URL . 'assets/css/public.css', array(), GOO_FORMS_VERSION );
		wp_register_script( 'goo-forms', GOO_FORMS_URL . 'assets/js/public.js', array(), GOO_FORMS_VERSION, array( 'strategy' => 'defer' ) );

		$asset = GOO_FORMS_DIR . 'build/block.asset.php';
		if ( file_exists( $asset ) ) {
			$meta = require $asset;
			wp_register_script( 'goo-forms-block', GOO_FORMS_URL . 'build/block.js', $meta['dependencies'], $meta['version'], true );
			register_block_type(
				'goo-forms/form',
				array(
					'api_version'     => '3',
					'title'           => __( 'Goo Form', 'goo-forms' ),
					'category'        => 'widgets',
					'icon'            => 'feedback',
					'attributes'      => array(
						'formId' => array(
							'type'    => 'integer',
							'default' => 0,
						),
					),
					'supports'        => array( 'html' => false ),
					'editor_script'   => 'goo-forms-block',
					'render_callback' => static fn( $atts ) => self::form( (int) ( $atts['formId'] ?? 0 ) ),
				)
			);
		}
	}

	/**
	 * Shortcode.
	 *
	 * @param array<string,mixed>|string $atts Attributes.
	 */
	public static function shortcode( $atts ): string {
		$atts = shortcode_atts( array( 'id' => 0 ), is_array( $atts ) ? $atts : array(), 'goo_form' );
		return self::form( absint( $atts['id'] ) );
	}

	/**
	 * A notice box.
	 *
	 * @param string $text  Text (plain).
	 * @param string $css   Extra class.
	 */
	private static function notice( string $text, string $css ): string {
		return '<div class="goo-notice ' . esc_attr( $css ) . '" role="alert">' . esc_html( $text ) . '</div>';
	}

	/**
	 * Markup of a form.
	 *
	 * @param int $id Form id.
	 */
	public static function form( int $id ): string {
		$form = Goo_Forms::get( $id );
		if ( ! $form || $form['is_trash'] ) {
			return current_user_can( 'goo_edit_forms' ) ? self::notice( __( 'Goo Forms: form not found.', 'goo-forms' ), 'goo-error' ) : '';
		}
		wp_enqueue_style( 'goo-forms' );
		wp_enqueue_script( 'goo-forms' );
		$wrap = '<div class="goo-form-wrap" id="goo-form-' . $id . '"' . ( is_rtl() ? ' dir="rtl"' : '' ) . '>';

		// After a successful submission (Post/Redirect/Get): show the confirmation once.
		$ticket = isset( $_GET['goo_done'] ) ? sanitize_key( wp_unslash( $_GET['goo_done'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- random one-time ticket.
		if ( preg_match( '/^[a-f0-9]{32}$/', $ticket ) ) {
			$done = get_transient( 'goo_done_' . $ticket );
			if ( is_array( $done ) && (int) $done[0] === $id ) {
				delete_transient( 'goo_done_' . $ticket );
				return $wrap . '<div class="goo-notice goo-success" role="status" tabindex="-1">' . wp_kses_post( (string) $done[1] ) . '</div></div>';
			}
		}

		$state  = Goo_Submission::state( $id );
		$reason = Goo_Submission::unavailable_reason( $form );
		if ( '' !== $reason ) {
			return $wrap . self::notice( $reason, 'goo-info' ) . '</div>';
		}

		$errors = $state['errors'] ?? array();
		$values = $state['values'] ?? array();
		$s      = $form['settings'];
		$out    = $wrap;
		if ( $s['showTitle'] ) {
			$out .= '<h3 class="goo-title">' . esc_html( $form['title'] ) . '</h3>';
		}
		if ( '' !== $s['description'] ) {
			$out .= '<p class="goo-description">' . esc_html( $s['description'] ) . '</p>';
		}
		if ( ! empty( $state['form_error'] ) ) {
			$out .= self::notice( $state['form_error'], 'goo-error' );
		}

		// Split into pages at each page break.
		$pages = array( array() );
		$names = array( '' );
		foreach ( $form['fields'] as $f ) {
			if ( 'page' === $f['type'] ) {
				$pages[] = array();
				$names[] = $f['label'];
				continue;
			}
			$pages[ count( $pages ) - 1 ][] = $f;
		}
		$multi    = count( $pages ) > 1;
		$logic    = array();
		$has_file = false;

		$out .= '<form class="goo-form goo-labels-' . esc_attr( $s['labelPlacement'] ) . '" method="post" action="#goo-form-' . $id . '" enctype="multipart/form-data">';
		if ( $multi && 'none' !== $s['progress'] ) {
			$out .= '<div class="goo-progress" data-type="' . esc_attr( $s['progress'] ) . '" aria-hidden="true"><div class="goo-progress-bar"><span></span></div><div class="goo-progress-text"></div></div>';
		}
		foreach ( $pages as $pi => $page_fields ) {
			$out .= '<div class="goo-page" data-page="' . (int) $pi . '"' . ( '' !== $names[ $pi ] ? ' data-title="' . esc_attr( $names[ $pi ] ) . '"' : '' ) . '>';
			foreach ( $page_fields as $f ) {
				$type = Goo_Fields::get( $f['type'] );
				$key  = (string) $f['id'];
				$hid  = 'goo-' . $id . '-' . $f['id'];
				if ( $f['conditionalLogic'] ) {
					$logic[ $key ] = $f['conditionalLogic'];
				}
				$has_file = $has_file || 'file' === $f['type'];
				$value    = array_key_exists( $key, $values ) ? $values[ $key ] : ( $state ? '' : $f['defaultValue'] );
				$input    = $type->render_input( $f, $value, $hid, 'goo_f[' . $f['id'] . ']' );
				if ( 'hidden' === $f['type'] ) {
					$out .= $input;
					continue;
				}
				$err  = (string) ( $errors[ $key ] ?? '' );
				$out .= '<div class="goo-field goo-field-' . esc_attr( $f['type'] ) . ( '' !== $f['cssClass'] ? ' ' . esc_attr( $f['cssClass'] ) : '' ) . ( '' !== $err ? ' goo-has-error' : '' ) . '" data-field="' . (int) $f['id'] . '">';
				if ( '' !== $f['label'] && $type->has_input() ) {
					$tag  = $type->has_choices() && 'select' !== $f['type'] ? 'div' : 'label';
					$out .= '<' . $tag . ' class="goo-label" id="' . esc_attr( $hid ) . '-label"' . ( 'label' === $tag ? ' for="' . esc_attr( $hid ) . '"' : '' ) . '>' . esc_html( $f['label'] ) . ( $f['required'] ? ' <span class="goo-required" aria-hidden="true">*</span>' : '' ) . '</' . $tag . '>';
				}
				$out .= '<div class="goo-input">' . $input;
				if ( '' !== $f['description'] ) {
					$out .= '<p class="goo-desc" id="' . esc_attr( $hid ) . '-desc">' . esc_html( $f['description'] ) . '</p>';
				}
				if ( '' !== $err ) {
					$out .= '<p class="goo-field-error" role="alert">' . esc_html( $err ) . '</p>';
				}
				$out .= '</div></div>';
			}
			$out .= '</div>';
		}

		if ( $s['honeypot'] ) {
			$out .= '<div class="goo-hp" aria-hidden="true"><label>' . esc_html__( 'Leave this field empty', 'goo-forms' ) . ' <input type="text" name="goo_hp_' . $id . '" value="" tabindex="-1" autocomplete="off"></label></div>';
		}
		$out .= '<input type="hidden" name="goo_form_id" value="' . $id . '">';
		$out .= '<input type="hidden" name="goo_token" value="' . esc_attr( Goo_Spam::token( $id, $state['start'] ?? null ) ) . '">';
		if ( is_user_logged_in() ) {
			$out .= wp_nonce_field( 'goo_submit_' . $id, 'goo_nonce', false, false );
		}
		$out .= '<div class="goo-footer">';
		if ( $multi ) {
			$out .= '<button type="button" class="goo-button goo-prev" hidden>' . esc_html__( 'Previous', 'goo-forms' ) . '</button>';
			$out .= '<button type="button" class="goo-button goo-next" hidden>' . esc_html__( 'Next', 'goo-forms' ) . '</button>';
		}
		$out .= '<button type="submit" class="goo-button goo-submit">' . esc_html( '' !== $form['button']['text'] ? $form['button']['text'] : __( 'Submit', 'goo-forms' ) ) . '</button>';
		$out .= '</div>';

		$config = array(
			'logic'    => $logic,
			'button'   => $form['button']['conditionalLogic'],
			'tokenUrl' => rest_url( 'goo-forms/v1/token/' . $id ),
			'hasError' => (bool) $state,
			'sending'  => __( 'Sending…', 'goo-forms' ),
			/* translators: 1: current page number, 2: number of pages. */
			'step'     => __( 'Step %1$s of %2$s', 'goo-forms' ),
		);
		$out   .= '<script type="application/json" class="goo-config">' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script>';
		return $out . '</form></div>';
	}
}
