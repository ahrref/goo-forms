<?php
/**
 * Conditional logic: sanitising rules and evaluating them on the server.
 *
 * The browser only decides what is shown. The server evaluates the same rules again on submit,
 * so a hidden field is never validated or saved, and a visible required field cannot be skipped.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Conditional logic.
 */
class Goo_Logic {

	const OPERATORS = array( 'is', 'isnot', '>', '<', 'contains', 'starts_with', 'ends_with' );

	/**
	 * Clean a logic object coming from the builder. Returns null when there is nothing usable.
	 *
	 * @param mixed $raw Raw value.
	 * @return array<string,mixed>|null
	 */
	public static function sanitize( $raw ): ?array {
		if ( ! is_array( $raw ) || empty( $raw['rules'] ) || ! is_array( $raw['rules'] ) ) {
			return null;
		}
		$rules = array();
		foreach ( array_slice( $raw['rules'], 0, 50 ) as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$fid = (int) ( $r['fieldId'] ?? 0 );
			$op  = (string) ( $r['operator'] ?? 'is' );
			if ( $fid < 1 || ! in_array( $op, self::OPERATORS, true ) ) {
				continue;
			}
			$rules[] = array(
				'fieldId'  => $fid,
				'operator' => $op,
				'value'    => Goo_Util::cut( sanitize_text_field( (string) ( $r['value'] ?? '' ) ), 500 ),
			);
		}
		if ( ! $rules ) {
			return null;
		}
		return array(
			'actionType' => 'hide' === ( $raw['actionType'] ?? '' ) ? 'hide' : 'show',
			'logicType'  => 'any' === ( $raw['logicType'] ?? '' ) ? 'any' : 'all',
			'rules'      => $rules,
		);
	}

	/**
	 * Does one rule match?
	 *
	 * @param array<string,mixed> $rule   Rule.
	 * @param array<string,mixed> $values Submitted values keyed by field id.
	 */
	public static function rule_matches( array $rule, array $values ): bool {
		$actual = $values[ (string) $rule['fieldId'] ] ?? '';
		$list   = is_array( $actual ) ? array_map( 'strval', $actual ) : array( (string) $actual );
		$want   = (string) $rule['value'];
		$op     = (string) $rule['operator'];

		if ( 'isnot' === $op ) {
			return ! in_array( $want, $list, true );
		}
		foreach ( $list as $v ) {
			switch ( $op ) {
				case 'is':
					$ok = $v === $want;
					break;
				case '>':
					$ok = is_numeric( $v ) && is_numeric( $want ) && (float) $v > (float) $want;
					break;
				case '<':
					$ok = is_numeric( $v ) && is_numeric( $want ) && (float) $v < (float) $want;
					break;
				case 'contains':
					$ok = '' !== $want && false !== mb_stripos( $v, $want );
					break;
				case 'starts_with':
					$ok = '' !== $want && 0 === mb_stripos( $v, $want );
					break;
				case 'ends_with':
					$ok = '' !== $want && mb_strtolower( mb_substr( $v, -mb_strlen( $want ) ) ) === mb_strtolower( $want );
					break;
				default:
					$ok = false;
			}
			if ( $ok ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Is the element that carries $logic in effect (shown / used)? No logic means yes.
	 *
	 * @param array<string,mixed>|null $logic  Logic object.
	 * @param array<string,mixed>      $values Values keyed by field id.
	 */
	public static function passes( ?array $logic, array $values ): bool {
		if ( ! $logic || empty( $logic['rules'] ) ) {
			return true;
		}
		$any   = 'any' === ( $logic['logicType'] ?? 'all' );
		$match = ! $any;
		foreach ( $logic['rules'] as $rule ) {
			$m = self::rule_matches( $rule, $values );
			if ( $any && $m ) {
				$match = true;
				break;
			}
			if ( ! $any && ! $m ) {
				$match = false;
				break;
			}
		}
		return 'hide' === ( $logic['actionType'] ?? 'show' ) ? ! $match : $match;
	}

	/**
	 * Ids of the fields that are visible for these values. A field that depends on a hidden field
	 * sees that field as empty, so chains of conditions resolve the same way as in the browser.
	 *
	 * @param array<int,array<string,mixed>> $fields Form fields.
	 * @param array<int|string,mixed>        $values Raw values keyed by field id.
	 * @return array<int,bool> field id => visible.
	 */
	public static function visible_fields( array $fields, array $values ): array {
		$visible = array();
		foreach ( $fields as $f ) {
			$visible[ (int) $f['id'] ] = true;
		}
		// Repeat until stable (bounded), so order of fields does not matter.
		for ( $pass = 0; $pass < 10; $pass++ ) {
			$effective = $values;
			foreach ( $visible as $id => $on ) {
				if ( ! $on ) {
					unset( $effective[ (string) $id ] );
				}
			}
			$changed = false;
			foreach ( $fields as $f ) {
				$id = (int) $f['id'];
				$on = self::passes( $f['conditionalLogic'] ?? null, $effective );
				if ( $on !== $visible[ $id ] ) {
					$visible[ $id ] = $on;
					$changed        = true;
				}
			}
			if ( ! $changed ) {
				break;
			}
		}
		return $visible;
	}
}
