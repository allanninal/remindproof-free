<?php
/**
 * The rule table (plan 3.2): every row from includes/rules/*.json, checked.
 *
 * The rows are passed in already decoded; reading the files is the WordPress
 * layer's job, so this stays pure (ArchitectureTest).
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Rule_Table {

	/** @var array<string,Remindproof_Rule> */
	private array $rules = array();

	/**
	 * @param list<array<string,mixed>> $rows Decoded rows from every rules file.
	 * @throws InvalidArgumentException On a bad row, a duplicate id, or a superseded_by that names no rule.
	 */
	public static function from_rows( array $rows ): self {
		$table = new self();
		foreach ( $rows as $row ) {
			$rule = Remindproof_Rule::from_array( $row );
			if ( isset( $table->rules[ $rule->id ] ) ) {
				throw new InvalidArgumentException( "Duplicate rule id {$rule->id}." );
			}
			$table->rules[ $rule->id ] = $rule;
		}
		foreach ( $table->rules as $rule ) {
			if ( null !== $rule->superseded_by && ! isset( $table->rules[ $rule->superseded_by ] ) ) {
				throw new InvalidArgumentException( "Rule {$rule->id} is superseded by {$rule->superseded_by}, which does not exist." );
			}
		}

		return $table;
	}

	/** @return array<string,Remindproof_Rule> */
	public function all(): array {
		return $this->rules;
	}

	public function get( string $id ): ?Remindproof_Rule {
		return $this->rules[ $id ] ?? null;
	}

	/**
	 * The rules in force: each row's default, changed by the merchant's choices.
	 * An unverified row is enabled only by an explicit choice (the settings screen
	 * names it as unverified before it saves).
	 *
	 * @param array<string,bool> $overrides Rule id => enabled, from settings.
	 * @return array<string,Remindproof_Rule>
	 */
	public function enabled( array $overrides = array() ): array {
		return array_filter(
			$this->rules,
			static fn( Remindproof_Rule $r ): bool => (bool) ( $overrides[ $r->id ] ?? $r->enabled_by_default )
		);
	}

	/**
	 * @return array<string,Remindproof_Rule>
	 */
	public function for_jurisdictions( array $jurisdictions, array $overrides = array() ): array {
		return array_filter(
			$this->enabled( $overrides ),
			static fn( Remindproof_Rule $r ): bool => in_array( $r->jurisdiction, $jurisdictions, true )
		);
	}
}
