<?php
/**
 * The intake form.
 *
 * Renders entirely from APCWM_Intake::schema(), so a question added there
 * appears here without this file changing.
 *
 * NO JAVASCRIPT. The person filling this in may be elderly, on a phone, on a
 * poor connection, or using a screen reader. A plain HTML form that works
 * everywhere beats a nicer one that sometimes does not - and there is nothing
 * here that needs scripting, because the repeatable person blocks are simply
 * rendered as a fixed set of empty blocks.
 *
 * @package APCWM_Casework_Manager
 * @since   0.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$apcwm_token      = isset( $apcwm_args['token'] ) ? $apcwm_args['token'] : '';
$apcwm_engagement = isset( $apcwm_args['engagement'] ) ? $apcwm_args['engagement'] : array();
$apcwm_answers    = isset( $apcwm_args['answers'] ) && is_array( $apcwm_args['answers'] ) ? $apcwm_args['answers'] : array();
$apcwm_error      = isset( $apcwm_args['error'] ) ? $apcwm_args['error'] : '';
$apcwm_saved      = ! empty( $apcwm_args['saved'] );
$apcwm_files      = isset( $apcwm_args['files'] ) ? $apcwm_args['files'] : array();

$apcwm_page_title = __( 'Your research enquiry', 'ap-casework-manager' );
require APCWM_PATH . 'public/partials/apcwm-header.php';
?>
<div class="apcwm-card">
	<h1><?php esc_html_e( 'Tell us about your research', 'ap-casework-manager' ); ?></h1>
	<p class="apcwm-lead">
		<?php esc_html_e( 'These questions help us understand what you are looking for and what you already have, so we can propose the right piece of work. The only things we must have are your name, your email address, what you want to find out, and your permission to hold your details. Everything else is optional - answer what you can and leave the rest.', 'ap-casework-manager' ); ?>
	</p>
	<p class="apcwm-lead">
		<?php esc_html_e( 'You do not have to finish in one go. Use "Save and finish later" and come back to this same link.', 'ap-casework-manager' ); ?>
	</p>
</div>

<?php if ( $apcwm_error ) : ?>
	<p class="apcwm-alert apcwm-alert--error"><?php echo esc_html( $apcwm_error ); ?></p>
<?php endif; ?>

<?php if ( $apcwm_saved ) : ?>
	<p class="apcwm-alert apcwm-alert--ok"><?php esc_html_e( 'Saved. You can close this page and come back to the same link whenever you like.', 'ap-casework-manager' ); ?></p>
<?php endif; ?>

<form
	method="post"
	action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
	enctype="multipart/form-data"
	class="apcwm-form">

	<input type="hidden" name="action" value="apcwm_intake_save" />
	<input type="hidden" name="apcwm_token" value="<?php echo esc_attr( $apcwm_token ); ?>" />
	<?php APCWM_Microsite::nonce_field( $apcwm_token ); ?>

	<?php foreach ( APCWM_Intake::schema() as $apcwm_section ) : ?>
		<section class="apcwm-card apcwm-section">
			<h2><?php echo esc_html( $apcwm_section['title'] ); ?></h2>
			<?php if ( ! empty( $apcwm_section['intro'] ) ) : ?>
				<p class="apcwm-section__intro"><?php echo esc_html( $apcwm_section['intro'] ); ?></p>
			<?php endif; ?>

			<?php
			foreach ( $apcwm_section['fields'] as $apcwm_field ) :
				// The answer is read from the array above, never a global: this
				// file is included inside a method, so its variables are local to
				// that method.
				$apcwm_key   = $apcwm_field['key'];
				$apcwm_id    = 'apcwm-' . str_replace( '_', '-', $apcwm_key );
				$apcwm_name  = 'apcwm[' . $apcwm_key . ']';
				$apcwm_value = isset( $apcwm_answers[ $apcwm_key ] ) ? $apcwm_answers[ $apcwm_key ] : '';
				$apcwm_req   = ! empty( $apcwm_field['required'] );
				?>

				<?php if ( 'subjects' === $apcwm_field['type'] ) : ?>
					<?php
					$apcwm_people = is_array( $apcwm_value ) ? $apcwm_value : array();
					// Always offer one more empty block than they have filled,
					// so there is somewhere to add the next person without a
					// button that needs scripting.
					$apcwm_slots = min( count( $apcwm_people ) + 1, APCWM_Intake::MAX_SUBJECTS );
					for ( $apcwm_i = 0; $apcwm_i < $apcwm_slots; $apcwm_i++ ) :
						$apcwm_person = isset( $apcwm_people[ $apcwm_i ] ) ? $apcwm_people[ $apcwm_i ] : array();
						?>
						<fieldset class="apcwm-person">
							<legend>
								<?php
								printf(
									/* translators: %d: person number. */
									esc_html__( 'Person %d', 'ap-casework-manager' ),
									(int) $apcwm_i + 1
								);
								?>
							</legend>
							<?php foreach ( $apcwm_field['blocks'] as $apcwm_sub ) : ?>
								<?php
								$apcwm_sub_id   = $apcwm_id . '-' . $apcwm_i . '-' . str_replace( '_', '-', $apcwm_sub['key'] );
								$apcwm_sub_name = 'apcwm[' . $apcwm_key . '][' . $apcwm_i . '][' . $apcwm_sub['key'] . ']';
								$apcwm_sub_val  = isset( $apcwm_person[ $apcwm_sub['key'] ] ) ? $apcwm_person[ $apcwm_sub['key'] ] : '';
								?>
								<p class="apcwm-field">
									<label for="<?php echo esc_attr( $apcwm_sub_id ); ?>"><?php echo esc_html( $apcwm_sub['label'] ); ?></label>
									<?php if ( 'textarea' === $apcwm_sub['type'] ) : ?>
										<textarea
											id="<?php echo esc_attr( $apcwm_sub_id ); ?>"
											name="<?php echo esc_attr( $apcwm_sub_name ); ?>"
											rows="<?php echo esc_attr( isset( $apcwm_sub['rows'] ) ? $apcwm_sub['rows'] : 3 ); ?>"><?php echo esc_textarea( $apcwm_sub_val ); ?></textarea>
									<?php else : ?>
										<input
											type="text"
											id="<?php echo esc_attr( $apcwm_sub_id ); ?>"
											name="<?php echo esc_attr( $apcwm_sub_name ); ?>"
											value="<?php echo esc_attr( $apcwm_sub_val ); ?>" />
									<?php endif; ?>
								</p>
							<?php endforeach; ?>
						</fieldset>
					<?php endfor; ?>

				<?php elseif ( 'uploads' === $apcwm_field['type'] ) : ?>
					<p class="apcwm-field">
						<label for="<?php echo esc_attr( $apcwm_id ); ?>"><?php echo esc_html( $apcwm_field['label'] ); ?></label>
						<input
							type="file"
							id="<?php echo esc_attr( $apcwm_id ); ?>"
							name="apcwm_uploads[]"
							multiple="multiple" />
						<span class="apcwm-help">
							<?php
							printf(
								/* translators: 1: list of file extensions, 2: maximum size. */
								esc_html__( 'You can upload %1$s files, up to %2$s each.', 'ap-casework-manager' ),
								esc_html( implode( ', ', array_keys( APCWM_Files::allowed_types() ) ) ),
								esc_html( size_format( APCWM_Files::max_size() ) )
							);
							?>
						</span>
					</p>
					<?php if ( $apcwm_files ) : ?>
						<div class="apcwm-uploaded">
							<p class="apcwm-help"><strong><?php esc_html_e( 'Already uploaded:', 'ap-casework-manager' ); ?></strong></p>
							<ul>
								<?php foreach ( $apcwm_files as $apcwm_file ) : ?>
									<li>
										<?php echo esc_html( $apcwm_file['original_name'] ); ?>
										<span class="apcwm-help">(<?php echo esc_html( size_format( (int) $apcwm_file['size_bytes'] ) ); ?>)</span>
									</li>
								<?php endforeach; ?>
							</ul>
						</div>
					<?php endif; ?>

				<?php elseif ( 'checklist' === $apcwm_field['type'] ) : ?>
					<fieldset class="apcwm-checklist">
						<legend><?php echo esc_html( $apcwm_field['label'] ); ?></legend>
						<?php
						$apcwm_picked = APCWM_Intake::as_list( $apcwm_value );
						foreach ( $apcwm_field['options'] as $apcwm_opt => $apcwm_label ) :
							?>
							<label class="apcwm-check">
								<input
									type="checkbox"
									name="<?php echo esc_attr( $apcwm_name ); ?>[]"
									value="<?php echo esc_attr( $apcwm_opt ); ?>"
									<?php checked( in_array( $apcwm_opt, $apcwm_picked, true ) ); ?> />
								<?php echo esc_html( $apcwm_label ); ?>
							</label>
						<?php endforeach; ?>
					</fieldset>

				<?php elseif ( 'consent' === $apcwm_field['type'] ) : ?>
					<fieldset class="apcwm-consent">
						<legend><?php echo esc_html( $apcwm_field['label'] ); ?></legend>
						<label class="apcwm-check">
							<input
								type="checkbox"
								name="<?php echo esc_attr( $apcwm_name ); ?>"
								value="1"
								<?php checked( ! empty( $apcwm_value ) ); ?>
								<?php echo $apcwm_req ? 'required' : ''; ?> />
							<span><?php echo esc_html( APCWM_Intake::consent_text() ); ?></span>
						</label>
					</fieldset>

				<?php elseif ( 'select' === $apcwm_field['type'] ) : ?>
					<p class="apcwm-field">
						<label for="<?php echo esc_attr( $apcwm_id ); ?>"><?php echo esc_html( $apcwm_field['label'] ); ?></label>
						<select id="<?php echo esc_attr( $apcwm_id ); ?>" name="<?php echo esc_attr( $apcwm_name ); ?>">
							<?php foreach ( $apcwm_field['options'] as $apcwm_opt => $apcwm_label ) : ?>
								<option value="<?php echo esc_attr( $apcwm_opt ); ?>" <?php selected( (string) $apcwm_value, (string) $apcwm_opt ); ?>>
									<?php echo esc_html( $apcwm_label ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</p>

				<?php elseif ( 'textarea' === $apcwm_field['type'] ) : ?>
					<p class="apcwm-field">
						<label for="<?php echo esc_attr( $apcwm_id ); ?>">
							<?php echo esc_html( $apcwm_field['label'] ); ?>
							<?php
							if ( $apcwm_req ) :
								?>
								<span class="apcwm-required">*</span><?php endif; ?>
						</label>
						<textarea
							id="<?php echo esc_attr( $apcwm_id ); ?>"
							name="<?php echo esc_attr( $apcwm_name ); ?>"
							rows="<?php echo esc_attr( isset( $apcwm_field['rows'] ) ? $apcwm_field['rows'] : 4 ); ?>"
							<?php echo $apcwm_req ? 'required' : ''; ?>><?php echo esc_textarea( (string) $apcwm_value ); ?></textarea>
						<?php if ( ! empty( $apcwm_field['description'] ) ) : ?>
							<span class="apcwm-help"><?php echo esc_html( $apcwm_field['description'] ); ?></span>
						<?php endif; ?>
					</p>

				<?php else : ?>
					<?php
					$apcwm_input_type = 'text';
					if ( 'email' === $apcwm_field['type'] ) {
						$apcwm_input_type = 'email';
					} elseif ( 'tel' === $apcwm_field['type'] ) {
						$apcwm_input_type = 'tel';
					} elseif ( 'url' === $apcwm_field['type'] ) {
						$apcwm_input_type = 'url';
					}
					?>
					<p class="apcwm-field">
						<label for="<?php echo esc_attr( $apcwm_id ); ?>">
							<?php echo esc_html( $apcwm_field['label'] ); ?>
							<?php
							if ( $apcwm_req ) :
								?>
								<span class="apcwm-required">*</span><?php endif; ?>
						</label>
						<input
							type="<?php echo esc_attr( $apcwm_input_type ); ?>"
							id="<?php echo esc_attr( $apcwm_id ); ?>"
							name="<?php echo esc_attr( $apcwm_name ); ?>"
							value="<?php echo esc_attr( (string) $apcwm_value ); ?>"
							<?php echo $apcwm_req ? 'required' : ''; ?> />
						<?php if ( ! empty( $apcwm_field['description'] ) ) : ?>
							<span class="apcwm-help"><?php echo esc_html( $apcwm_field['description'] ); ?></span>
						<?php endif; ?>
					</p>
				<?php endif; ?>

			<?php endforeach; ?>
		</section>
	<?php endforeach; ?>

	<div class="apcwm-card apcwm-actions">
		<button type="submit" name="apcwm_save" value="1" class="apcwm-button apcwm-button--quiet">
			<?php esc_html_e( 'Save and finish later', 'ap-casework-manager' ); ?>
		</button>
		<button type="submit" name="apcwm_submit" value="1" class="apcwm-button">
			<?php esc_html_e( 'Send this to my researcher', 'ap-casework-manager' ); ?>
		</button>
		<p class="apcwm-help">
			<?php esc_html_e( 'Once you send it, the form closes and your researcher is told. You will not be able to change it afterwards, so send it when you are ready.', 'ap-casework-manager' ); ?>
		</p>
	</div>
</form>
<?php
require APCWM_PATH . 'public/partials/apcwm-footer.php';
