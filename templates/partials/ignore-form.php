<?php
/**
 * "Add a word or phrase" to the Ignore List: on the Ignore List page, the
 * Spell Check list and a post's Details page. Handled by Splecheh_AdminForms
 * on admin_init, which brings the editor back to the page it was sent from.
 *
 * Expects:
 * - $splecheh_ignore_language string The language picked at first.
 * - $splecheh_ignore_compact  bool   (optional) One line with a short label,
 *                                    for the list and Details pages.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$splecheh_ignore_choices = Splecheh_PostLanguage::choices();
if ( '' !== $splecheh_ignore_language && ! isset( $splecheh_ignore_choices[ $splecheh_ignore_language ] ) ) {
	$splecheh_ignore_choices[ $splecheh_ignore_language ] = strtoupper( $splecheh_ignore_language );
}
$splecheh_ignore_compact = ! empty( $splecheh_ignore_compact );
?>
<form method="post" class="splecheh-ignore-form" style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:8px 0 12px;">
	<?php wp_nonce_field( 'splecheh_add_ignored' ); ?>
	<?php if ( $splecheh_ignore_compact ) : ?>
		<strong><?php esc_html_e( 'Add to the Ignore List:', 'splecheh' ); ?></strong>
	<?php endif; ?>
	<label>
		<?php esc_html_e( 'Language', 'splecheh' ); ?>
		<select name="language" required>
			<?php foreach ( $splecheh_ignore_choices as $code => $name ) : ?>
				<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $code, $splecheh_ignore_language ); ?>>
					<?php echo esc_html( $name . ' (' . strtoupper( $code ) . ')' ); ?>
				</option>
			<?php endforeach; ?>
		</select>
	</label>
	<label>
		<?php esc_html_e( 'Word or phrase', 'splecheh' ); ?>
		<input type="text" name="word" value="" size="30" placeholder="Steam Deck" required>
	</label>
	<button type="submit" name="splecheh_add_ignored" value="1" class="button<?php echo $splecheh_ignore_compact ? '' : ' button-primary'; ?>">
		<?php esc_html_e( 'Add', 'splecheh' ); ?>
	</button>
</form>
