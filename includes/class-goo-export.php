<?php
/**
 * Export of entries as CSV or Excel (.xlsx). Nothing is written to disk on the web root.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Export.
 */
class Goo_Export {

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_post_goo_forms_export', array( __CLASS__, 'handle' ) );
	}

	/**
	 * Make a cell safe for spreadsheet programs: a value that starts like a formula is prefixed
	 * with an apostrophe, so it is shown as text instead of being run (CSV / formula injection).
	 *
	 * @param string $v Value.
	 */
	public static function cell( string $v ): string {
		$v = str_replace( "\0", '', $v );
		return ( '' !== $v && false !== strpos( "=+-@\t\r", $v[0] ) ) ? "'" . $v : $v;
	}

	/**
	 * Link that starts an export.
	 *
	 * @param int                 $form_id Form id.
	 * @param array<string,mixed> $args    format, status, from, to.
	 */
	public static function url( int $form_id, array $args = array() ): string {
		return wp_nonce_url(
			add_query_arg(
				array_merge(
					$args,
					array(
						'action' => 'goo_forms_export',
						'form'   => $form_id,
					)
				),
				admin_url( 'admin-post.php' )
			),
			'goo_forms_export_' . $form_id
		);
	}

	/**
	 * Header row and a function that turns an entry into a row.
	 *
	 * @param array<string,mixed> $form Form.
	 * @return array{0:string[],1:callable}
	 */
	public static function columns( array $form ): array {
		$fields = Goo_Forms::input_fields( $form );
		$head   = array( __( 'Entry', 'goo-forms' ), __( 'Date', 'goo-forms' ) );
		foreach ( $fields as $f ) {
			/* translators: %d: field number. */
			$head[] = '' !== $f['label'] ? $f['label'] : sprintf( __( 'Field %d', 'goo-forms' ), $f['id'] );
		}
		$row = static function ( array $e ) use ( $fields ): array {
			$out = array( (string) $e['id'], get_date_from_gmt( $e['date_created'], 'Y-m-d H:i' ) );
			foreach ( $fields as $f ) {
				$out[] = Goo_Fields::get( $f['type'] )->to_text( $e['values'][ (string) $f['id'] ] ?? '', $f );
			}
			return array_map( array( __CLASS__, 'cell' ), $out );
		};
		return array( array_map( array( __CLASS__, 'cell' ), $head ), $row );
	}

	/**
	 * Run an export for a user who may export.
	 */
	public static function handle(): void {
		$form_id = isset( $_GET['form'] ) ? absint( $_GET['form'] ) : 0;
		if ( ! current_user_can( 'goo_export_entries' ) || ! check_admin_referer( 'goo_forms_export_' . $form_id ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'goo-forms' ), 403 );
		}
		$form = Goo_Forms::get( $form_id );
		if ( ! $form ) {
			wp_die( esc_html__( 'Form not found.', 'goo-forms' ), 404 );
		}
		$format             = 'xlsx' === ( $_GET['format'] ?? '' ) && class_exists( 'ZipArchive' ) ? 'xlsx' : 'csv';
		$args               = array(
			'status'   => sanitize_key( wp_unslash( $_GET['status'] ?? 'active' ) ),
			'from'     => sanitize_text_field( wp_unslash( $_GET['from'] ?? '' ) ),
			'to'       => sanitize_text_field( wp_unslash( $_GET['to'] ?? '' ) ),
			'per_page' => 500,
			'order'    => 'ASC',
		);
		list( $head, $row ) = self::columns( $form );
		$rows               = array( $head );
		$page               = 1;
		$max                = (int) apply_filters( 'goo_forms_export_max_rows', 50000 );
		do {
			$res  = Goo_Entries::query( $form_id, array_merge( $args, array( 'page' => $page ) ) );
			$got  = count( $res['entries'] );
			$have = count( $rows ) + $got;
			foreach ( $res['entries'] as $e ) {
				$rows[] = $row( $e );
			}
			++$page;
		} while ( 500 === $got && $have <= $max );

		Goo_Log::add( 'export', 'form', $form_id, $format . ' ' . ( count( $rows ) - 1 ) );
		$name = 'goo-form-' . $form_id . '-' . gmdate( 'Y-m-d' );
		nocache_headers();
		header( 'X-Content-Type-Options: nosniff' );
		if ( 'xlsx' === $format ) {
			$bin = self::xlsx( $rows );
			header( 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
			header( 'Content-Disposition: attachment; filename="' . $name . '.xlsx"' );
			header( 'Content-Length: ' . strlen( $bin ) );
			echo $bin; // phpcs:ignore WordPress.Security.EscapeOutput -- binary file.
			exit;
		}
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- BOM so Excel reads Arabic correctly.
		foreach ( $rows as $r ) {
			fputcsv( $out, $r, ',', '"', '' );
		}
		exit;
	}

	/**
	 * Build a minimal .xlsx (one sheet, text cells) in memory.
	 *
	 * @param array<int,string[]> $rows Rows.
	 */
	public static function xlsx( array $rows ): string {
		$col = static function ( int $i ): string {
			$s = '';
			for ( ++$i; $i > 0; $i = intdiv( $i - 1, 26 ) ) {
				$s = chr( 65 + ( $i - 1 ) % 26 ) . $s;
			}
			return $s;
		};
		$xml = '';
		foreach ( array_values( $rows ) as $ri => $r ) {
			$xml .= '<row r="' . ( $ri + 1 ) . '">';
			foreach ( array_values( $r ) as $ci => $v ) {
				// Characters XML 1.0 does not allow are removed; the rest is escaped.
				$v    = (string) preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $v );
				$xml .= '<c r="' . $col( $ci ) . ( $ri + 1 ) . '" t="inlineStr"' . ( 0 === $ri ? ' s="1"' : '' ) . '><is><t xml:space="preserve">' . htmlspecialchars( Goo_Util::cut( $v, 32000 ), ENT_XML1 | ENT_QUOTES, 'UTF-8' ) . '</t></is></c>';
			}
			$xml .= '</row>';
		}
		$rtl   = is_rtl() ? ' rightToLeft="1"' : '';
		$files = array(
			'[Content_Types].xml'        => '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
			'_rels/.rels'                => '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
			'xl/workbook.xml'            => '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Entries" sheetId="1" r:id="rId1"/></sheets></workbook>',
			'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
			'xl/styles.xml'              => '<?xml version="1.0" encoding="UTF-8"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Arial"/></font><font><b/><sz val="11"/><name val="Arial"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs></styleSheet>',
			'xl/worksheets/sheet1.xml'   => '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"' . $rtl . '/></sheetViews><sheetData>' . $xml . '</sheetData></worksheet>',
		);
		$tmp   = wp_tempnam( 'goo-xlsx' );
		$zip   = new ZipArchive();
		$zip->open( $tmp, ZipArchive::OVERWRITE );
		foreach ( $files as $path => $content ) {
			$zip->addFromString( $path, $content );
		}
		$zip->close();
		$bin = (string) file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		wp_delete_file( $tmp );
		return $bin;
	}
}
