<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The add / remove forms are handled in Splecheh_AdminForms, before any output.

$ignore_list = Splecheh_IgnoreList::get_all();
ksort( $ignore_list );

// The language picked in the admin's language filter, else the Settings language.
$splecheh_ignore_language = Splecheh_PostLanguage::for_admin_list();
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Ignore List', 'splecheh' ); ?></h1>
	<?php Splecheh_AdminForms::render_notice(); ?>
	<p><?php esc_html_e( 'Words and phrases spell check should not flag, per language: added with "Ignore always" on the Spell Check Details page, or below.', 'splecheh' ); ?></p>
	<ul style="list-style:disc;padding-left:20px;">
		<li><?php esc_html_e( 'A word (e.g. "gimp") is never flagged in a post of that language.', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'A phrase (e.g. "Steam Deck") stops its words being flagged where the whole phrase is in the sentence. Spell check looks at one word at a time, so it flags "Steam" and "Deck" separately; "Deck" on its own elsewhere is still flagged.', 'splecheh' ); ?></li>
	</ul>

	<h2><?php esc_html_e( 'Add a word or phrase', 'splecheh' ); ?></h2>
	<?php include SPLECHEH_DIR . 'templates/partials/ignore-form.php'; ?>

	<?php if ( empty( $ignore_list ) ) : ?>
		<p><?php esc_html_e( 'No words or phrases have been ignored yet.', 'splecheh' ); ?></p>
	<?php endif; ?>

	<?php foreach ( $ignore_list as $language => $words ) :
		if ( empty( $words ) ) {
			continue;
		}
		sort( $words );
		?>
		<h2><?php echo esc_html( strtoupper( $language ) ); ?></h2>
		<table class="wp-list-table widefat striped" style="max-width:500px;">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Word or phrase', 'splecheh' ); ?></th>
					<th><?php esc_html_e( 'Actions', 'splecheh' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $words as $word ) : ?>
				<tr>
					<td><?php echo esc_html( $word ); ?></td>
					<td>
						<form method="post" style="display:inline;">
							<?php wp_nonce_field( 'splecheh_remove_ignored' ); ?>
							<input type="hidden" name="language" value="<?php echo esc_attr( $language ); ?>">
							<input type="hidden" name="word" value="<?php echo esc_attr( $word ); ?>">
							<button type="submit" name="splecheh_remove_ignored" value="1" class="button button-small">
								<?php esc_html_e( 'Remove', 'splecheh' ); ?>
							</button>
						</form>
					</td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endforeach; ?>
</div>
