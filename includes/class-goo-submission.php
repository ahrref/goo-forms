<?php
/**
 * Handling a submitted form.
 *
 * Order of checks: form available → login nonce → rate limit → one-time token → values and
 * conditional logic re-evaluated on the server → validation → files stored last → entry saved.
 * After success the browser is redirected (Post/Redirect/Get), so a refresh cannot submit twice.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Submission.
 */
class Goo_Submission {

	/**
	 * State of a failed submission, used to show the form again: form id => errors, values, form error, start time.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private static array $state = array();

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_handle' ), 1 );
	}

	/**
	 * State of a form in this request.
	 *
	 * @param int $form_id Form id.
	 * @return array<string,mixed>|null
	 */
	public static function state( int $form_id ): ?array {
		return self::$state[ $form_id ] ?? null;
	}

	/**
	 * Why the form cannot be filled in right now ('' = it can).
	 *
	 * @param array<string,mixed> $form Form.
	 */
	public static function unavailable_reason( array $form ): string {
		$s = $form['settings'];
		if ( ! $form['is_active'] || $form['is_trash'] ) {
			return __( 'This form is not available.', 'goo-forms' );
		}
		if ( $s['requireLogin'] && ! is_user_logged_in() ) {
			return '' !== $s['requireLoginMessage'] ? $s['requireLoginMessage'] : __( 'Please log in to fill in this form.', 'goo-forms' );
		}
		if ( $s['schedule'] ) {
			$now   = current_datetime()->format( 'Y-m-d\TH:i' ); // Site time zone, like the builder shows.
			$start = $s['scheduleStart'];
			$end   = $s['scheduleEnd'];
			if ( ( '' !== $start && $now < $start ) || ( '' !== $end && $now > $end ) ) {
				return '' !== $s['scheduleMessage'] ? $s['scheduleMessage'] : __( 'This form is not open at the moment.', 'goo-forms' );
			}
		}
		if ( $s['limitEntries'] && $s['limitCount'] > 0 ) {
			$since = '';
			if ( '' !== $s['limitPeriod'] ) {
				$since = gmdate( 'Y-m-d H:i:s', (int) strtotime( '-1 ' . $s['limitPeriod'] ) );
			}
			if ( Goo_Entries::count_since( (int) $form['id'], $since ) >= $s['limitCount'] ) {
				return '' !== $s['limitMessage'] ? $s['limitMessage'] : __( 'This form has reached its limit of submissions.', 'goo-forms' );
			}
		}
		return '';
	}

	/**
	 * Entry point.
	 */
	public static function maybe_handle(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce for logged-in users and signed token for everyone are checked in handle().
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! isset( $_POST['goo_form_id'] ) ) {
			return;
		}
		$form = Goo_Forms::get( absint( $_POST['goo_form_id'] ) );
		// phpcs:enable
		if ( $form ) {
			self::handle( $form );
		}
	}

	/**
	 * Stop with an error shown above the form.
	 *
	 * @param int    $form_id Form id.
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 */
	private static function fail( int $form_id, string $message, int $status = 400 ): void {
		self::$state[ $form_id ] = array(
			'form_error' => $message,
			'errors'     => array(),
			'values'     => array(),
			'start'      => null,
		);
		status_header( $status );
		nocache_headers();
	}

	/**
	 * Process a submission of $form.
	 *
	 * @param array<string,mixed> $form Form.
	 */
	public static function handle( array $form ): void {
		$id = (int) $form['id'];
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$reason = self::unavailable_reason( $form );
		if ( '' !== $reason ) {
			self::fail( $id, $reason, 403 );
			return;
		}
		// Logged-in visitors: classic CSRF nonce. (Anonymous submissions carry no authority to abuse.)
		if ( is_user_logged_in() && ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['goo_nonce'] ?? '' ) ), 'goo_submit_' . $id ) ) {
			self::fail( $id, __( 'Your session has expired. Please reload the page and try again.', 'goo-forms' ), 403 );
			return;
		}
		if ( ! Goo_Spam::rate_ok( $id ) ) {
			self::fail( $id, __( 'Too many attempts. Please wait a few minutes and try again.', 'goo-forms' ), 429 );
			return;
		}
		$start = Goo_Spam::check_token( sanitize_text_field( wp_unslash( $_POST['goo_token'] ?? '' ) ), $id );
		if ( ! $start ) {
			self::fail( $id, __( 'This form has expired or was already sent. Please reload the page and try again.', 'goo-forms' ) );
			return;
		}

		// Values. Each field type cleans its own value; nothing else from the request is read.
		$post   = isset( $_POST['goo_f'] ) && is_array( $_POST['goo_f'] ) ? wp_unslash( $_POST['goo_f'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$fields = Goo_Forms::input_fields( $form );
		$values = array();
		foreach ( $fields as $f ) {
			$values[ (string) $f['id'] ] = Goo_Fields::get( $f['type'] )->read( $f, $post );
		}
		$visible = Goo_Logic::visible_fields( $form['fields'], $values );
		$errors  = array();
		$uploads = array();
		foreach ( $fields as $f ) {
			$key  = (string) $f['id'];
			$type = Goo_Fields::get( $f['type'] );
			if ( empty( $visible[ $f['id'] ] ) ) {
				unset( $values[ $key ] ); // Hidden by logic: not validated, not saved.
				continue;
			}
			if ( 'file' === $f['type'] ) {
				$file = $_FILES[ 'goo_file_' . $f['id'] ] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- checked in Goo_Uploads::store().
				$has  = is_array( $file ) && ! is_array( $file['name'] ?? null ) && UPLOAD_ERR_NO_FILE !== (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE );
				if ( $has ) {
					$uploads[ $key ] = array( $file, $f );
				} elseif ( $f['required'] ) {
					$errors[ $key ] = __( 'Please choose a file.', 'goo-forms' );
				}
				unset( $values[ $key ] );
				continue;
			}
			if ( $type->is_empty( $values[ $key ] ) ) {
				if ( $f['required'] ) {
					$errors[ $key ] = __( 'This field is required.', 'goo-forms' );
				}
				continue;
			}
			$err = $type->validate( $values[ $key ], $f );
			if ( '' !== $err ) {
				$errors[ $key ] = $err;
			}
		}
		// phpcs:enable

		/**
		 * Extra validation. Return the errors array (field id => message).
		 */
		$errors = (array) apply_filters( 'goo_forms_validation', $errors, $values, $form );

		// Files are stored only when everything else is valid, so failed attempts leave nothing behind.
		$stored = array();
		if ( ! $errors ) {
			foreach ( $uploads as $key => $u ) {
				$res = Goo_Uploads::store( $u[0], $u[1], $id );
				if ( is_wp_error( $res ) ) {
					$errors[ $key ] = $res->get_error_message();
					break;
				}
				$stored[ $key ] = $res;
			}
			if ( $errors ) {
				foreach ( $stored as $s ) {
					Goo_Uploads::delete( $s['file'] );
				}
			}
		}
		if ( $errors ) {
			self::$state[ $id ] = array(
				'form_error' => __( 'Please correct the highlighted fields.', 'goo-forms' ),
				'errors'     => $errors,
				'values'     => $values,
				'start'      => $start,
			);
			status_header( 422 );
			nocache_headers();
			return;
		}
		$values = $stored + $values; // Union keeps the field ids as keys (array_merge would renumber them).

		// Spam signals: the entry is kept as spam and the visitor sees the normal confirmation.
		$s       = $form['settings'];
		$trap    = wp_unslash( $_POST[ 'goo_hp_' . $id ] ?? '' ); // phpcs:ignore WordPress.Security
		$is_spam = ( $s['honeypot'] && ( ! is_string( $trap ) || '' !== trim( $trap ) ) )
			|| ( $s['speedCheck'] && ( time() - $start ) < $s['speedSeconds'] );
		$is_spam = (bool) apply_filters( 'goo_forms_is_spam', $is_spam, $values, $form );

		$entry_id = Goo_Entries::create( $form, $values, $is_spam ? 'spam' : 'active' );
		if ( ! $entry_id ) {
			foreach ( $stored as $st ) {
				Goo_Uploads::delete( $st['file'] );
			}
			self::fail( $id, __( 'Your submission could not be saved. Please try again.', 'goo-forms' ), 500 );
			return;
		}
		$entry = array(
			'id'           => $entry_id,
			'form_id'      => $id,
			'date_created' => Goo_Util::now(),
			'values'       => $values,
		);
		if ( ! $is_spam ) {
			Goo_Notifications::send( $form, $entry );
			/**
			 * A new entry was saved.
			 */
			do_action( 'goo_forms_after_submission', $entry, $form );
		}

		$confirmation = Goo_Confirmations::resolve( $form, $entry );
		nocache_headers();
		if ( 'redirect' === $confirmation['type'] ) {
			wp_redirect( $confirmation['url'], 303, 'Goo Forms' ); // phpcs:ignore WordPress.Security.SafeRedirect -- address set by a form editor, http/https only.
			exit;
		}
		$ticket = bin2hex( random_bytes( 16 ) );
		set_transient( 'goo_done_' . $ticket, array( $id, $confirmation['html'] ), 10 * MINUTE_IN_SECONDS );
		$back = wp_validate_redirect( (string) wp_get_referer(), home_url( '/' ) );
		wp_safe_redirect( add_query_arg( 'goo_done', $ticket, remove_query_arg( 'goo_done', $back ) ) . '#goo-form-' . $id, 303, 'Goo Forms' );
		exit;
	}
}
