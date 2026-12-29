<?php
/**
 * The two button labels section 312k BGB prescribes (plan 3.6). Constants, not
 * translatable strings: a translation, a merchant setting or a filter must not
 * be able to change them, so they never pass through __() (DeLabelsTest).
 *
 * Pure: no WordPress, no clock, no I/O (ArchitectureTest).
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_De_Labels {

	/** §312k Abs. 1 Satz 2: the cancellation button ("Kündigungsschaltfläche"). */
	public const CANCEL_BUTTON = 'Verträge hier kündigen';

	/** §312k Abs. 2 Satz 2 Nr. 2: the confirmation button ("Bestätigungsschaltfläche"). */
	public const CONFIRM_BUTTON = 'jetzt kündigen';
}
