<?php
/**
 * Dashboard screens: forms list, builder, entries, settings.
 * Every action checks a capability and a nonce; every value printed is escaped.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin.
 */
class Goo_Admin {

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_goo_forms_action', array( __CLASS__, 'form_action' ) );
		add_action( 'admin_post_goo_forms_entries', array( __CLASS__, 'entries_action' ) );
		add_action( 'admin_post_goo_forms_settings', array( __CLASS__, 'save_settings' ) );
	}

	/**
	 * Admin page URL.
	 *
	 * @param string              $page Page slug.
	 * @param array<string,mixed> $args Query args.
	 */
	public static function url( string $page = 'goo-forms', array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Menu.
	 */
	public static function menu(): void {
		$cap = current_user_can( 'goo_edit_forms' ) ? 'goo_edit_forms' : 'goo_view_entries';
		add_menu_page( 'Goo Forms', 'Goo Forms', $cap, 'goo-forms', array( __CLASS__, 'page_forms' ), 'dashicons-feedback', 30 );
		add_submenu_page( 'goo-forms', __( 'Forms', 'goo-forms' ), __( 'Forms', 'goo-forms' ), $cap, 'goo-forms', array( __CLASS__, 'page_forms' ) );
		add_submenu_page( 'goo-forms', __( 'New form', 'goo-forms' ), __( 'New form', 'goo-forms' ), 'goo_edit_forms', 'goo-forms-edit', array( __CLASS__, 'page_builder' ) );
		add_submenu_page( 'goo-forms', __( 'Entries', 'goo-forms' ), __( 'Entries', 'goo-forms' ), 'goo_view_entries', 'goo-forms-entries', array( __CLASS__, 'page_entries' ) );
		add_submenu_page( 'goo-forms', __( 'Settings', 'goo-forms' ), __( 'Settings', 'goo-forms' ), 'goo_manage_settings', 'goo-forms-settings', array( __CLASS__, 'page_settings' ) );
	}

	/**
	 * Scripts and styles of our screens only.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( string $hook ): void {
		if ( false === strpos( $hook, 'goo-forms' ) ) {
			return;
		}
		wp_enqueue_style( 'goo-forms-admin', GOO_FORMS_URL . 'assets/css/admin.css', array( 'wp-components' ), GOO_FORMS_VERSION );
		$asset = GOO_FORMS_DIR . 'build/builder.asset.php';
		if ( false === strpos( $hook, 'goo-forms-edit' ) || ! file_exists( $asset ) || ! current_user_can( 'goo_edit_forms' ) ) {
			return;
		}
		$meta = require $asset;
		wp_enqueue_script( 'goo-forms-builder', GOO_FORMS_URL . 'build/builder.js', $meta['dependencies'], $meta['version'], true );
		wp_add_inline_script(
			'goo-forms-builder',
			'window.gooBuilder = ' . wp_json_encode(
				array(
					'formId'     => isset( $_GET['form'] ) ? absint( $_GET['form'] ) : 0, // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					'fieldTypes' => Goo_Fields::describe(),
					'extensions' => Goo_Uploads::safe_extensions(),
					'listUrl'    => self::url(),
					'editUrl'    => self::url( 'goo-forms-edit' ),
					'entriesUrl' => self::url( 'goo-forms-entries' ),
					'i18n'       => self::builder_strings(),
				),
				JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
			) . ';',
			'before'
		);
	}

	/**
	 * Texts of the builder (translated here, so the script needs no separate translation files).
	 *
	 * @return array<string,string>
	 */
	private static function builder_strings(): array {
		return array(
			'newForm'             => __( 'New form', 'goo-forms' ),
			'formTitle'           => __( 'Form title', 'goo-forms' ),
			'save'                => __( 'Save', 'goo-forms' ),
			'saving'              => __( 'Saving…', 'goo-forms' ),
			'saved'               => __( 'Saved.', 'goo-forms' ),
			'saveFailed'          => __( 'The form could not be saved.', 'goo-forms' ),
			'loadFailed'          => __( 'The form could not be loaded.', 'goo-forms' ),
			'unsaved'             => __( 'You have unsaved changes.', 'goo-forms' ),
			'backToForms'         => __( 'All forms', 'goo-forms' ),
			'viewEntries'         => __( 'Entries', 'goo-forms' ),
			'shortcode'           => __( 'Shortcode', 'goo-forms' ),
			'tabFields'           => __( 'Fields', 'goo-forms' ),
			'tabSettings'         => __( 'Settings', 'goo-forms' ),
			'tabNotifications'    => __( 'Notifications', 'goo-forms' ),
			'tabConfirmations'    => __( 'Confirmations', 'goo-forms' ),
			'addField'            => __( 'Add a field', 'goo-forms' ),
			'emptyCanvas'         => __( 'Click a field type to add it, or drag it here.', 'goo-forms' ),
			'fieldSettings'       => __( 'Field settings', 'goo-forms' ),
			'selectField'         => __( 'Select a field to edit it.', 'goo-forms' ),
			'label'               => __( 'Label', 'goo-forms' ),
			'description'         => __( 'Description', 'goo-forms' ),
			'required'            => __( 'Required', 'goo-forms' ),
			'placeholder'         => __( 'Placeholder', 'goo-forms' ),
			'defaultValue'        => __( 'Default value', 'goo-forms' ),
			'cssClass'            => __( 'CSS class', 'goo-forms' ),
			'maxLength'           => __( 'Maximum characters (0 = no limit)', 'goo-forms' ),
			'min'                 => __( 'Minimum', 'goo-forms' ),
			'max'                 => __( 'Maximum', 'goo-forms' ),
			'dateMin'             => __( 'Earliest date', 'goo-forms' ),
			'dateMax'             => __( 'Latest date', 'goo-forms' ),
			'content'             => __( 'Content', 'goo-forms' ),
			'allowedExtensions'   => __( 'Allowed file types', 'goo-forms' ),
			'maxFileSize'         => __( 'Maximum size in MB (0 = site default)', 'goo-forms' ),
			'choices'             => __( 'Choices', 'goo-forms' ),
			'choiceText'          => __( 'Text', 'goo-forms' ),
			'choiceValue'         => __( 'Value', 'goo-forms' ),
			'addChoice'           => __( 'Add choice', 'goo-forms' ),
			'remove'              => __( 'Remove', 'goo-forms' ),
			'duplicate'           => __( 'Duplicate', 'goo-forms' ),
			'moveUp'              => __( 'Move up', 'goo-forms' ),
			'moveDown'            => __( 'Move down', 'goo-forms' ),
			'fieldId'             => __( 'Field ID', 'goo-forms' ),
			'logic'               => __( 'Conditional logic', 'goo-forms' ),
			'logicEnable'         => __( 'Use conditional logic', 'goo-forms' ),
			'show'                => __( 'Show', 'goo-forms' ),
			'hide'                => __( 'Hide', 'goo-forms' ),
			'use'                 => __( 'Use', 'goo-forms' ),
			'dontUse'             => __( 'Do not use', 'goo-forms' ),
			'ifAll'               => __( 'if all rules match', 'goo-forms' ),
			'ifAny'               => __( 'if any rule matches', 'goo-forms' ),
			'addRule'             => __( 'Add rule', 'goo-forms' ),
			'op_is'               => __( 'is', 'goo-forms' ),
			'op_isnot'            => __( 'is not', 'goo-forms' ),
			'op_gt'               => __( 'greater than', 'goo-forms' ),
			'op_lt'               => __( 'less than', 'goo-forms' ),
			'op_contains'         => __( 'contains', 'goo-forms' ),
			'op_starts_with'      => __( 'starts with', 'goo-forms' ),
			'op_ends_with'        => __( 'ends with', 'goo-forms' ),
			'noLogicFields'       => __( 'Add another input field first.', 'goo-forms' ),
			'buttonText'          => __( 'Submit button text', 'goo-forms' ),
			'buttonLogic'         => __( 'Submit button', 'goo-forms' ),
			'showTitle'           => __( 'Show the form title', 'goo-forms' ),
			'labelPlacement'      => __( 'Label position', 'goo-forms' ),
			'labelTop'            => __( 'Above the field', 'goo-forms' ),
			'labelSide'           => __( 'Beside the field', 'goo-forms' ),
			'progress'            => __( 'Progress indicator (multi-page)', 'goo-forms' ),
			'progressBar'         => __( 'Bar', 'goo-forms' ),
			'progressSteps'       => __( 'Step text only', 'goo-forms' ),
			'progressNone'        => __( 'None', 'goo-forms' ),
			'restrictions'        => __( 'Restrictions', 'goo-forms' ),
			'limitEntries'        => __( 'Limit the number of entries', 'goo-forms' ),
			'limitCount'          => __( 'Number of entries', 'goo-forms' ),
			'limitPeriod'         => __( 'Period', 'goo-forms' ),
			'periodAll'           => __( 'In total', 'goo-forms' ),
			'periodDay'           => __( 'Per day', 'goo-forms' ),
			'periodWeek'          => __( 'Per week', 'goo-forms' ),
			'periodMonth'         => __( 'Per month', 'goo-forms' ),
			'periodYear'          => __( 'Per year', 'goo-forms' ),
			'limitMessage'        => __( 'Message when the limit is reached', 'goo-forms' ),
			'schedule'            => __( 'Open the form only between two dates', 'goo-forms' ),
			'scheduleStart'       => __( 'Opens', 'goo-forms' ),
			'scheduleEnd'         => __( 'Closes', 'goo-forms' ),
			'scheduleMessage'     => __( 'Message when the form is closed', 'goo-forms' ),
			'requireLogin'        => __( 'Only logged-in users', 'goo-forms' ),
			'requireLoginMessage' => __( 'Message for visitors who are not logged in', 'goo-forms' ),
			'spam'                => __( 'Spam protection', 'goo-forms' ),
			'honeypot'            => __( 'Hidden trap field (honeypot)', 'goo-forms' ),
			'speedCheck'          => __( 'Mark very fast submissions as spam', 'goo-forms' ),
			'speedSeconds'        => __( 'Minimum seconds to fill in the form', 'goo-forms' ),
			'privacy'             => __( 'Privacy', 'goo-forms' ),
			'preventIP'           => __( 'Do not store the visitor’s IP address', 'goo-forms' ),
			'retentionPolicy'     => __( 'Old entries', 'goo-forms' ),
			'retain'              => __( 'Keep', 'goo-forms' ),
			'trash'               => __( 'Move to trash', 'goo-forms' ),
			'delete'              => __( 'Delete for good', 'goo-forms' ),
			'retentionDays'       => __( 'After this many days', 'goo-forms' ),
			'addNotification'     => __( 'Add notification', 'goo-forms' ),
			'name'                => __( 'Name', 'goo-forms' ),
			'active'              => __( 'Active', 'goo-forms' ),
			'sendTo'              => __( 'Send to', 'goo-forms' ),
			'sendToHelp'          => __( 'Email addresses separated by commas. You can use {admin_email} and {field:ID} of an email field.', 'goo-forms' ),
			'toEmail'             => __( 'Fixed addresses', 'goo-forms' ),
			'toRouting'           => __( 'By rules (routing)', 'goo-forms' ),
			'routingEmail'        => __( 'Send to this address', 'goo-forms' ),
			'fromName'            => __( 'Sender name', 'goo-forms' ),
			'replyTo'             => __( 'Reply-To', 'goo-forms' ),
			'bcc'                 => __( 'BCC', 'goo-forms' ),
			'subject'             => __( 'Subject', 'goo-forms' ),
			'message'             => __( 'Message', 'goo-forms' ),
			'messageHelp'         => __( 'Tags: {all_fields} {field:ID} {form_title} {entry_id} {date} {site_name}. Leave empty to send all fields.', 'goo-forms' ),
			'addConfirmation'     => __( 'Add confirmation', 'goo-forms' ),
			'defaultConfirmation' => __( 'Default (used when no other confirmation matches)', 'goo-forms' ),
			'type'                => __( 'Type', 'goo-forms' ),
			'typeMessage'         => __( 'Show a message', 'goo-forms' ),
			'typePage'            => __( 'Go to a page of this site', 'goo-forms' ),
			'typeRedirect'        => __( 'Go to an address', 'goo-forms' ),
			'pageId'              => __( 'Page ID', 'goo-forms' ),
			'url'                 => __( 'Address (https://…)', 'goo-forms' ),
			'queryString'         => __( 'Query string (optional), e.g. name={field:1}', 'goo-forms' ),
			'untitled'            => __( '(no label)', 'goo-forms' ),
		);
	}

	/**
	 * Stop unless the user has the capability. Each handler then checks its nonce itself.
	 *
	 * @param string $cap Capability.
	 */
	private static function guard( string $cap ): void {
		if ( ! current_user_can( $cap ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'goo-forms' ), 403 );
		}
	}

	/**
	 * Forms list actions (POST).
	 */
	public static function form_action(): void {
		self::guard( 'goo_edit_forms' );
		check_admin_referer( 'goo_forms_action' );
		$id = isset( $_POST['form'] ) ? absint( $_POST['form'] ) : 0;
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		switch ( $do ) {
			case 'duplicate':
				Goo_Forms::duplicate( $id );
				break;
			case 'trash':
				Goo_Forms::update( $id, array( 'is_trash' => true ) );
				break;
			case 'restore':
				Goo_Forms::update( $id, array( 'is_trash' => false ) );
				break;
			case 'activate':
			case 'deactivate':
				Goo_Forms::update( $id, array( 'is_active' => 'activate' === $do ) );
				break;
			case 'delete':
				if ( current_user_can( 'goo_edit_entries' ) ) {
					Goo_Forms::delete( $id );
				}
				break;
		}
		wp_safe_redirect( self::url( 'goo-forms', in_array( $do, array( 'restore', 'delete' ), true ) ? array( 'view' => 'trash' ) : array() ) );
		exit;
	}

	/**
	 * Entries bulk / single actions (POST).
	 */
	public static function entries_action(): void {
		self::guard( 'goo_edit_entries' );
		check_admin_referer( 'goo_forms_entries' );
		$form_id = isset( $_POST['form'] ) ? absint( $_POST['form'] ) : 0;
		$do      = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$ids     = array_slice( array_filter( array_map( 'absint', (array) wp_unslash( $_POST['ids'] ?? array() ) ) ), 0, 500 );
		$map     = array(
			'read'    => array( 'is_read' => true ),
			'unread'  => array( 'is_read' => false ),
			'star'    => array( 'is_starred' => true ),
			'unstar'  => array( 'is_starred' => false ),
			'spam'    => array( 'status' => 'spam' ),
			'trash'   => array( 'status' => 'trash' ),
			'restore' => array( 'status' => 'active' ),
		);
		foreach ( $ids as $id ) {
			$entry = Goo_Entries::get( $id );
			if ( ! $entry || $entry['form_id'] !== $form_id ) {
				continue; // Only entries of the form the action was sent for.
			}
			if ( 'delete' === $do ) {
				Goo_Entries::delete( $id );
			} elseif ( isset( $map[ $do ] ) ) {
				Goo_Entries::update_flags( $id, $map[ $do ] );
			}
		}
		if ( $ids && ( 'delete' === $do || isset( $map[ $do ] ) ) ) {
			Goo_Log::add( 'entries_' . $do, 'form', $form_id, (string) count( $ids ) );
		}
		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'active';
		wp_safe_redirect(
			self::url(
				'goo-forms-entries',
				array(
					'form'   => $form_id,
					'status' => $status,
				)
			)
		);
		exit;
	}

	/**
	 * Save the plugin settings (POST).
	 */
	public static function save_settings(): void {
		self::guard( 'goo_manage_settings' );
		check_admin_referer( 'goo_forms_settings' );
		$header  = strtoupper( preg_replace( '/[^A-Za-z_]/', '', (string) wp_unslash( $_POST['trust_proxy_header'] ?? '' ) ) );
		$allowed = array( '', 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP' );
		update_option(
			'goo_forms_settings',
			array(
				'rate_limit'         => max( 0, min( 1000, absint( $_POST['rate_limit'] ?? 10 ) ) ),
				'rate_window'        => max( 60, min( DAY_IN_SECONDS, absint( $_POST['rate_window'] ?? 600 ) ) ),
				'max_upload_mb'      => max( 1, min( 100, absint( $_POST['max_upload_mb'] ?? 5 ) ) ),
				'log_days'           => max( 1, min( 3650, absint( $_POST['log_days'] ?? 90 ) ) ),
				'delete_on_remove'   => empty( $_POST['delete_on_remove'] ) ? 0 : 1,
				'trust_proxy_header' => in_array( $header, $allowed, true ) ? $header : '',
			),
			false
		);
		Goo_Log::add( 'settings_save', 'settings' );
		wp_safe_redirect( self::url( 'goo-forms-settings', array( 'updated' => 1 ) ) );
		exit;
	}

	/**
	 * A small POST button (form + nonce).
	 *
	 * @param string              $action  admin-post action.
	 * @param string              $nonce   Nonce action.
	 * @param array<string,mixed> $fields  Hidden fields.
	 * @param string              $label   Button text.
	 * @param string              $confirm Confirmation question ('' = none).
	 */
	private static function post_button( string $action, string $nonce, array $fields, string $label, string $confirm = '' ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="goo-inline"' . ( '' !== $confirm ? ' onsubmit="return confirm(this.dataset.q)" data-q="' . esc_attr( $confirm ) . '"' : '' ) . '>';
		wp_nonce_field( $nonce );
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		foreach ( $fields as $k => $v ) {
			echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( (string) $v ) . '">';
		}
		echo '<button type="submit" class="button-link' . ( '' !== $confirm ? ' goo-danger' : '' ) . '">' . esc_html( $label ) . '</button></form>';
	}

	/**
	 * Forms list.
	 */
	public static function page_forms(): void {
		$trash = 'trash' === ( $_GET['view'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$forms = Goo_Forms::all( $trash );
		$edit  = current_user_can( 'goo_edit_forms' );
		echo '<div class="wrap goo-admin"><h1 class="wp-heading-inline">Goo Forms</h1>';
		if ( $edit ) {
			echo ' <a class="page-title-action" href="' . esc_url( self::url( 'goo-forms-edit' ) ) . '">' . esc_html__( 'New form', 'goo-forms' ) . '</a>';
		}
		echo '<hr class="wp-header-end"><ul class="subsubsub"><li><a href="' . esc_url( self::url() ) . '"' . ( $trash ? '' : ' class="current"' ) . '>' . esc_html__( 'Forms', 'goo-forms' ) . '</a> | </li><li><a href="' . esc_url( self::url( 'goo-forms', array( 'view' => 'trash' ) ) ) . '"' . ( $trash ? ' class="current"' : '' ) . '>' . esc_html__( 'Trash', 'goo-forms' ) . '</a></li></ul>';
		echo '<table class="wp-list-table widefat striped"><thead><tr><th>' . esc_html__( 'Title', 'goo-forms' ) . '</th><th>' . esc_html__( 'Shortcode', 'goo-forms' ) . '</th><th>' . esc_html__( 'Entries', 'goo-forms' ) . '</th><th>' . esc_html__( 'Status', 'goo-forms' ) . '</th><th>' . esc_html__( 'Updated', 'goo-forms' ) . '</th></tr></thead><tbody>';
		if ( ! $forms ) {
			echo '<tr><td colspan="5">' . esc_html( $trash ? __( 'The trash is empty.', 'goo-forms' ) : __( 'No forms yet. Create your first form.', 'goo-forms' ) ) . '</td></tr>';
		}
		foreach ( $forms as $f ) {
			$entries_url = self::url( 'goo-forms-entries', array( 'form' => $f['id'] ) );
			echo '<tr><td><strong>';
			if ( $edit && ! $trash ) {
				echo '<a href="' . esc_url( self::url( 'goo-forms-edit', array( 'form' => $f['id'] ) ) ) . '">' . esc_html( $f['title'] ) . '</a>';
			} else {
				echo esc_html( $f['title'] );
			}
			echo '</strong><div class="row-actions visible">';
			if ( $edit ) {
				if ( $trash ) {
					self::post_button(
						'goo_forms_action',
						'goo_forms_action',
						array(
							'form' => $f['id'],
							'do'   => 'restore',
						),
						__( 'Restore', 'goo-forms' )
					);
					if ( current_user_can( 'goo_edit_entries' ) ) {
						echo ' | ';
						self::post_button(
							'goo_forms_action',
							'goo_forms_action',
							array(
								'form' => $f['id'],
								'do'   => 'delete',
							),
							__( 'Delete for good', 'goo-forms' ),
							__( 'Delete this form and all its entries and files? This cannot be undone.', 'goo-forms' )
						);
					}
				} else {
					echo '<a href="' . esc_url( self::url( 'goo-forms-edit', array( 'form' => $f['id'] ) ) ) . '">' . esc_html__( 'Edit', 'goo-forms' ) . '</a> | ';
					self::post_button(
						'goo_forms_action',
						'goo_forms_action',
						array(
							'form' => $f['id'],
							'do'   => 'duplicate',
						),
						__( 'Duplicate', 'goo-forms' )
					);
					echo ' | ';
					self::post_button(
						'goo_forms_action',
						'goo_forms_action',
						array(
							'form' => $f['id'],
							'do'   => $f['is_active'] ? 'deactivate' : 'activate',
						),
						$f['is_active'] ? __( 'Deactivate', 'goo-forms' ) : __( 'Activate', 'goo-forms' )
					);
					echo ' | ';
					self::post_button(
						'goo_forms_action',
						'goo_forms_action',
						array(
							'form' => $f['id'],
							'do'   => 'trash',
						),
						__( 'Trash', 'goo-forms' )
					);
				}
			}
			echo '</div></td><td><code>[goo_form id="' . (int) $f['id'] . '"]</code></td><td>';
			if ( current_user_can( 'goo_view_entries' ) ) {
				echo '<a href="' . esc_url( $entries_url ) . '">' . (int) $f['entries'] . '</a>';
			} else {
				echo (int) $f['entries'];
			}
			echo '</td><td>' . esc_html( $f['is_active'] ? __( 'Active', 'goo-forms' ) : __( 'Inactive', 'goo-forms' ) ) . '</td><td>' . esc_html( get_date_from_gmt( $f['date_updated'], 'Y-m-d H:i' ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Builder screen (React mounts here).
	 */
	public static function page_builder(): void {
		echo '<div class="wrap goo-admin"><div id="goo-builder-root">';
		if ( ! file_exists( GOO_FORMS_DIR . 'build/builder.js' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'The form builder files are missing. Install a release package of the plugin, or run “npm run build”.', 'goo-forms' ) . '</p></div>';
		}
		echo '</div></div>';
	}

	/**
	 * Entries screens.
	 */
	public static function page_entries(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only screens.
		$form_id = isset( $_GET['form'] ) ? absint( $_GET['form'] ) : 0;
		$form    = Goo_Forms::get( $form_id );
		echo '<div class="wrap goo-admin">';
		if ( ! $form ) {
			echo '<h1>' . esc_html__( 'Entries', 'goo-forms' ) . '</h1><p>' . esc_html__( 'Choose a form:', 'goo-forms' ) . '</p><ul class="ul-disc">';
			foreach ( Goo_Forms::all() as $f ) {
				echo '<li><a href="' . esc_url( self::url( 'goo-forms-entries', array( 'form' => $f['id'] ) ) ) . '">' . esc_html( $f['title'] ) . '</a> (' . (int) $f['entries'] . ')</li>';
			}
			echo '</ul></div>';
			return;
		}
		$entry_id = isset( $_GET['entry'] ) ? absint( $_GET['entry'] ) : 0;
		if ( $entry_id ) {
			self::entry_detail( $form, $entry_id );
			echo '</div>';
			return;
		}
		$status = in_array( $_GET['status'] ?? '', Goo_Entries::STATUSES, true ) ? sanitize_key( $_GET['status'] ) : 'active';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$page   = max( 1, absint( $_GET['paged'] ?? 1 ) );
		// phpcs:enable
		$res    = Goo_Entries::query(
			$form_id,
			array(
				'status'   => $status,
				'search'   => $search,
				'page'     => $page,
				'per_page' => 25,
			)
		);
		$counts = Goo_Entries::counts( $form_id );
		$fields = array_slice( array_values( array_filter( Goo_Forms::input_fields( $form ), static fn( $f ) => ! in_array( $f['type'], array( 'hidden', 'file' ), true ) ) ), 0, 4 );
		$can    = current_user_can( 'goo_edit_entries' );
		$labels = array(
			'active' => __( 'Entries', 'goo-forms' ),
			'spam'   => __( 'Spam', 'goo-forms' ),
			'trash'  => __( 'Trash', 'goo-forms' ),
		);

		/* translators: %s: form title. */
		echo '<h1 class="wp-heading-inline">' . esc_html( sprintf( __( 'Entries: %s', 'goo-forms' ), $form['title'] ) ) . '</h1>';
		if ( current_user_can( 'goo_export_entries' ) ) {
			echo ' <a class="page-title-action" href="' . esc_url(
				Goo_Export::url(
					$form_id,
					array(
						'format' => 'csv',
						'status' => $status,
					)
				)
			) . '">' . esc_html__( 'Export CSV', 'goo-forms' ) . '</a>';
			echo ' <a class="page-title-action" href="' . esc_url(
				Goo_Export::url(
					$form_id,
					array(
						'format' => 'xlsx',
						'status' => $status,
					)
				)
			) . '">' . esc_html__( 'Export Excel', 'goo-forms' ) . '</a>';
		}
		echo '<hr class="wp-header-end"><ul class="subsubsub">';
		$tabs = array();
		foreach ( $labels as $k => $l ) {
			$tabs[] = '<li><a href="' . esc_url(
				self::url(
					'goo-forms-entries',
					array(
						'form'   => $form_id,
						'status' => $k,
					)
				)
			) . '"' . ( $k === $status ? ' class="current"' : '' ) . '>' . esc_html( $l ) . ' <span class="count">(' . (int) $counts[ $k ] . ')</span></a>';
		}
		echo wp_kses_post( implode( ' | </li>', $tabs ) . '</li>' );
		echo '</ul><form method="get" class="search-box"><input type="hidden" name="page" value="goo-forms-entries"><input type="hidden" name="form" value="' . (int) $form_id . '"><input type="hidden" name="status" value="' . esc_attr( $status ) . '"><input type="search" name="s" value="' . esc_attr( $search ) . '"> <button class="button">' . esc_html__( 'Search', 'goo-forms' ) . '</button></form>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'goo_forms_entries' );
		echo '<input type="hidden" name="action" value="goo_forms_entries"><input type="hidden" name="form" value="' . (int) $form_id . '"><input type="hidden" name="status" value="' . esc_attr( $status ) . '">';
		if ( $can ) {
			$bulk = 'trash' === $status || 'spam' === $status
				? array(
					'restore' => __( 'Restore', 'goo-forms' ),
					'delete'  => __( 'Delete for good', 'goo-forms' ),
				)
				: array(
					'read'   => __( 'Mark as read', 'goo-forms' ),
					'unread' => __( 'Mark as unread', 'goo-forms' ),
					'star'   => __( 'Add star', 'goo-forms' ),
					'unstar' => __( 'Remove star', 'goo-forms' ),
					'spam'   => __( 'Mark as spam', 'goo-forms' ),
					'trash'  => __( 'Move to trash', 'goo-forms' ),
				);
			echo '<div class="tablenav top"><select name="do"><option value="">' . esc_html__( 'Bulk actions', 'goo-forms' ) . '</option>';
			foreach ( $bulk as $k => $l ) {
				echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</option>';
			}
			echo '</select> <button class="button">' . esc_html__( 'Apply', 'goo-forms' ) . '</button></div>';
		}
		echo '<table class="wp-list-table widefat striped"><thead><tr>';
		if ( $can ) {
			echo '<td class="check-column"><input type="checkbox" onclick="document.querySelectorAll(\'.goo-cb\').forEach(function(c){c.checked=event.target.checked})" aria-label="' . esc_attr__( 'Select all', 'goo-forms' ) . '"></td>';
		}
		echo '<th>#</th>';
		foreach ( $fields as $f ) {
			echo '<th>' . esc_html( '' !== $f['label'] ? $f['label'] : '#' . $f['id'] ) . '</th>';
		}
		echo '<th>' . esc_html__( 'Date', 'goo-forms' ) . '</th></tr></thead><tbody>';
		if ( ! $res['entries'] ) {
			echo '<tr><td colspan="' . ( count( $fields ) + 3 ) . '">' . esc_html__( 'Nothing here.', 'goo-forms' ) . '</td></tr>';
		}
		foreach ( $res['entries'] as $e ) {
			$url = self::url(
				'goo-forms-entries',
				array(
					'form'  => $form_id,
					'entry' => $e['id'],
				)
			);
			echo '<tr class="' . ( $e['is_read'] ? '' : 'goo-unread' ) . '">';
			if ( $can ) {
				echo '<th class="check-column"><input type="checkbox" class="goo-cb" name="ids[]" value="' . (int) $e['id'] . '"></th>';
			}
			echo '<td><a href="' . esc_url( $url ) . '">' . ( $e['is_starred'] ? '★ ' : '' ) . (int) $e['id'] . '</a></td>';
			foreach ( $fields as $f ) {
				echo '<td>' . esc_html( wp_html_excerpt( Goo_Fields::get( $f['type'] )->to_text( $e['values'][ (string) $f['id'] ] ?? '', $f ), 80, '…' ) ) . '</td>';
			}
			echo '<td>' . esc_html( get_date_from_gmt( $e['date_created'], 'Y-m-d H:i' ) ) . '</td></tr>';
		}
		echo '</tbody></table></form>';
		$pages = (int) ceil( $res['total'] / 25 );
		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post(
				(string) paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%' ),
						'format'  => '',
						'current' => $page,
						'total'   => $pages,
					)
				)
			) . '</div></div>';
		}
		echo '</div>';
	}

	/**
	 * One entry.
	 *
	 * @param array<string,mixed> $form     Form.
	 * @param int                 $entry_id Entry id.
	 */
	private static function entry_detail( array $form, int $entry_id ): void {
		$entry = Goo_Entries::get( $entry_id );
		$back  = self::url( 'goo-forms-entries', array( 'form' => $form['id'] ) );
		if ( ! $entry || $entry['form_id'] !== $form['id'] ) {
			echo '<h1>' . esc_html__( 'Entry not found.', 'goo-forms' ) . '</h1><p><a href="' . esc_url( $back ) . '">' . esc_html__( 'Back to entries', 'goo-forms' ) . '</a></p>';
			return;
		}
		if ( ! $entry['is_read'] ) {
			Goo_Entries::update_flags( $entry_id, array( 'is_read' => true ) );
		}
		/* translators: %d: entry number. */
		echo '<h1>' . esc_html( sprintf( __( 'Entry #%d', 'goo-forms' ), $entry_id ) ) . '</h1><p><a href="' . esc_url( $back ) . '">← ' . esc_html__( 'Back to entries', 'goo-forms' ) . '</a></p>';
		echo '<table class="widefat striped goo-entry"><tbody>';
		foreach ( Goo_Forms::input_fields( $form ) as $f ) {
			$v = $entry['values'][ (string) $f['id'] ] ?? '';
			echo '<tr><th scope="row">' . esc_html( '' !== $f['label'] ? $f['label'] : '#' . $f['id'] ) . '</th><td>';
			if ( 'file' === $f['type'] && is_array( $v ) && ! empty( $v['file'] ) ) {
				echo '<a href="' . esc_url( Goo_Uploads::url( $entry_id, (int) $f['id'] ) ) . '">' . esc_html( (string) $v['name'] ) . '</a> (' . esc_html( size_format( (int) $v['size'] ) ) . ')';
			} else {
				echo nl2br( esc_html( Goo_Fields::get( $f['type'] )->to_text( $v, $f ) ) );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table><h2>' . esc_html__( 'Details', 'goo-forms' ) . '</h2><table class="widefat striped goo-entry"><tbody>';
		$user = $entry['created_by'] ? get_userdata( $entry['created_by'] ) : null;
		$meta = array(
			__( 'Date', 'goo-forms' )       => get_date_from_gmt( $entry['date_created'], 'Y-m-d H:i:s' ),
			__( 'Status', 'goo-forms' )     => $entry['status'],
			__( 'User', 'goo-forms' )       => $user ? $user->user_login : '—',
			__( 'IP address', 'goo-forms' ) => '' !== $entry['ip'] ? $entry['ip'] : '—',
			__( 'Page', 'goo-forms' )       => $entry['source_url'],
			__( 'Browser', 'goo-forms' )    => $entry['user_agent'],
		);
		foreach ( $meta as $k => $v ) {
			echo '<tr><th scope="row">' . esc_html( $k ) . '</th><td>' . esc_html( (string) $v ) . '</td></tr>';
		}
		echo '</tbody></table>';
		if ( current_user_can( 'goo_edit_entries' ) ) {
			echo '<p class="goo-entry-actions">';
			$base = array(
				'form'   => $form['id'],
				'ids[]'  => $entry_id,
				'status' => 'active',
			);
			if ( 'active' === $entry['status'] ) {
				self::post_button( 'goo_forms_entries', 'goo_forms_entries', $base + array( 'do' => $entry['is_starred'] ? 'unstar' : 'star' ), $entry['is_starred'] ? __( 'Remove star', 'goo-forms' ) : __( 'Add star', 'goo-forms' ) );
				echo ' | ';
				self::post_button( 'goo_forms_entries', 'goo_forms_entries', $base + array( 'do' => 'spam' ), __( 'Mark as spam', 'goo-forms' ) );
				echo ' | ';
				self::post_button( 'goo_forms_entries', 'goo_forms_entries', $base + array( 'do' => 'trash' ), __( 'Move to trash', 'goo-forms' ) );
			} else {
				self::post_button( 'goo_forms_entries', 'goo_forms_entries', $base + array( 'do' => 'restore' ), __( 'Restore', 'goo-forms' ) );
				echo ' | ';
				self::post_button( 'goo_forms_entries', 'goo_forms_entries', $base + array( 'do' => 'delete' ), __( 'Delete for good', 'goo-forms' ), __( 'Delete this entry and its files? This cannot be undone.', 'goo-forms' ) );
			}
			echo '</p>';
		}
	}

	/**
	 * Settings and activity log.
	 */
	public static function page_settings(): void {
		$s = Goo_Util::settings();
		echo '<div class="wrap goo-admin"><h1>' . esc_html__( 'Goo Forms settings', 'goo-forms' ) . '</h1>';
		if ( isset( $_GET['updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Settings saved.', 'goo-forms' ) . '</p></div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'goo_forms_settings' );
		echo '<input type="hidden" name="action" value="goo_forms_settings"><table class="form-table" role="presentation"><tbody>';
		$num = static function ( string $key, string $label, string $help, int $min, int $max ) use ( $s ): void {
			echo '<tr><th scope="row"><label for="goo-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><input type="number" class="small-text" id="goo-' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" min="' . (int) $min . '" max="' . (int) $max . '" value="' . (int) $s[ $key ] . '"><p class="description">' . esc_html( $help ) . '</p></td></tr>';
		};
		$num( 'rate_limit', __( 'Submission limit', 'goo-forms' ), __( 'Attempts allowed per visitor and form in the period below. 0 = no limit.', 'goo-forms' ), 0, 1000 );
		$num( 'rate_window', __( 'Limit period (seconds)', 'goo-forms' ), __( 'Length of the period, in seconds.', 'goo-forms' ), 60, DAY_IN_SECONDS );
		$num( 'max_upload_mb', __( 'Maximum upload size (MB)', 'goo-forms' ), __( 'Used by file fields that do not set their own limit.', 'goo-forms' ), 1, 100 );
		$num( 'log_days', __( 'Keep the activity log (days)', 'goo-forms' ), __( 'Older lines are deleted automatically.', 'goo-forms' ), 1, 3650 );
		echo '<tr><th scope="row"><label for="goo-proxy">' . esc_html__( 'Visitor address behind a proxy', 'goo-forms' ) . '</label></th><td><select id="goo-proxy" name="trust_proxy_header">';
		foreach ( array(
			''                      => __( 'Not behind a proxy (default)', 'goo-forms' ),
			'HTTP_CF_CONNECTING_IP' => 'Cloudflare (CF-Connecting-IP)',
			'HTTP_X_FORWARDED_FOR'  => 'X-Forwarded-For',
			'HTTP_X_REAL_IP'        => 'X-Real-IP',
		) as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $s['trust_proxy_header'], $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select><p class="description">' . esc_html__( 'Choose a header only if the site really is behind that proxy; otherwise visitors could fake their address and escape the submission limit.', 'goo-forms' ) . '</p></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'When the plugin is deleted', 'goo-forms' ) . '</th><td><label><input type="checkbox" name="delete_on_remove" value="1"' . checked( (int) $s['delete_on_remove'], 1, false ) . '> ' . esc_html__( 'Delete all forms, entries, uploaded files and settings', 'goo-forms' ) . '</label></td></tr>';
		echo '</tbody></table>';
		submit_button();
		echo '</form>';
		echo '<h2>' . esc_html__( 'Activity log', 'goo-forms' ) . '</h2><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Date', 'goo-forms' ) . '</th><th>' . esc_html__( 'User', 'goo-forms' ) . '</th><th>' . esc_html__( 'Action', 'goo-forms' ) . '</th><th>' . esc_html__( 'Details', 'goo-forms' ) . '</th></tr></thead><tbody>';
		foreach ( Goo_Log::latest( 100 ) as $l ) {
			$u = $l->user_id ? get_userdata( (int) $l->user_id ) : null;
			echo '<tr><td>' . esc_html( get_date_from_gmt( $l->created_at, 'Y-m-d H:i' ) ) . '</td><td>' . esc_html( $u ? $u->user_login : '—' ) . '</td><td>' . esc_html( $l->action ) . '</td><td>' . esc_html( trim( $l->object_type . ' #' . $l->object_id . ' ' . $l->details ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
