<?php
/**
 * Small printers the plugin's tabs share: a form posting to admin-post.php,
 * fields as rows of WordPress's own settings table (`form-table`, as QRSVP's
 * screens and WordPress's Settings use: the label beside the field, its
 * explanation under it, stacked by WordPress on a phone), cards, notices and
 * copy boxes. Everything is escaped where it's printed.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Form and field printers.
 */
final class MERAF_Blogger_Admin_UI {

	/**
	 * Opens a form that posts to admin-post.php with an action and a nonce
	 * named after it.
	 *
	 * @param string               $action The admin-post action.
	 * @param array<string, mixed> $hidden More hidden fields.
	 * @param bool                 $files  Whether it uploads a file.
	 */
	public static function open_form( string $action, array $hidden = [], bool $files = false ): void {
		printf(
			'<form method="post" action="%s"%s>',
			esc_url( admin_url( 'admin-post.php' ) ),
			$files ? ' enctype="multipart/form-data"' : ''
		);
		printf( '<input type="hidden" name="action" value="%s">', esc_attr( $action ) );
		foreach ( $hidden as $name => $value ) {
			printf( '<input type="hidden" name="%s" value="%s">', esc_attr( (string) $name ), esc_attr( (string) $value ) );
		}
		wp_nonce_field( $action );
	}

	/**
	 * Closes a form with its button.
	 *
	 * @param string $label   The button's words.
	 * @param string $class   The button's classes.
	 * @param string $confirm A question to confirm first, or ''.
	 */
	public static function close_form( string $label, string $class = 'button button-primary', string $confirm = '' ): void {
		printf(
			'<p class="mb-actions"><button type="submit" class="%s"%s>%s</button></p></form>',
			esc_attr( $class ),
			'' !== $confirm ? ' data-mb-confirm="' . esc_attr( $confirm ) . '"' : '',
			esc_html( $label )
		);
	}

	/**
	 * Opens a settings table for the field rows that follow.
	 */
	public static function table_open(): void {
		echo '<table class="form-table mb-form-table" role="presentation"><tbody>';
	}

	/**
	 * Closes a settings table.
	 */
	public static function table_close(): void {
		echo '</tbody></table>';
	}

	/**
	 * A one-line text field. Classes are WordPress's own: regular-text by
	 * default, large-text for a long one, small-text for a number.
	 *
	 * @param string               $name  The field's name.
	 * @param string               $label Its label.
	 * @param string               $value Its value.
	 * @param string               $help  What it's for, shown under it.
	 * @param array<string, mixed> $attrs More attributes (type, class, placeholder…; id to
	 *                                    choose the id, for fields repeated on one page).
	 */
	public static function text( string $name, string $label, string $value, string $help = '', array $attrs = [] ): void {
		$id = isset( $attrs['id'] ) ? (string) $attrs['id'] : self::id( $name );
		unset( $attrs['id'] );
		$attrs = array_merge(
			[
				'type'  => 'text',
				'class' => 'regular-text',
			],
			$attrs
		);
		self::row_open( $label, $id );
		self::input( $id, $name, $value, $help, $attrs );
		self::help( $help, $id );
		self::row_close();
	}

	/**
	 * A page on this website or another website's address, as a choice:
	 * each has its own field under it, and only the chosen one shows.
	 * "{name}_where" says which (site or other); "{name}" is the path on
	 * this website, with its address shown before the field, and
	 * "{name}_other" a whole address. The save reads only the chosen field
	 * (MERAF_Blogger_Admin::save()), so what's left in the hidden one never
	 * wins. Which is chosen is read from the stored value: websites have
	 * their own niche and their own structure, and a call to action may
	 * well be on another website (a plugin's page on WordPress.org, a shop).
	 *
	 * @param string $name       The field's name.
	 * @param string $label      Its label.
	 * @param string $value      Its value (a path, or a whole address).
	 * @param string $site_help  What to type for a page on this website.
	 * @param string $other_help What to type for another website's.
	 */
	public static function page_or_address( string $name, string $label, string $value, string $site_help, string $other_help ): void {
		$outside = MERAF_Blogger_Links::is_outside( $value );
		$choices = [
			'site'  => [
				'words' => __( 'A page on this website', 'meraf-automated-blogger' ),
				'field' => $name,
				'value' => $outside ? '' : $value,
				'help'  => $site_help,
				'attrs' => [ 'placeholder' => '/pricing/' ],
			],
			'other' => [
				'words' => __( 'Another website’s address', 'meraf-automated-blogger' ),
				'field' => $name . '_other',
				'value' => $outside ? $value : '',
				'help'  => $other_help,
				// Not type="url": a hidden field the browser finds invalid
				// stops the form ("not focusable") without showing why.
				'attrs' => [
					'placeholder' => 'https://',
					'inputmode'   => 'url',
				],
			],
		];

		self::row_open( $label, '' );
		printf( '<fieldset><legend class="screen-reader-text">%s</legend>', esc_html( $label ) );
		foreach ( $choices as $where => $choice ) {
			$chosen   = ( 'other' === $where ) === $outside;
			$radio_id = self::id( $name . '_where_' . $where );
			$field_id = self::id( $choice['field'] );
			printf(
				'<label class="mb-choice" id="%1$s-label" for="%1$s"><input type="radio" id="%1$s" name="%2$s" value="%3$s"%4$s> %5$s</label>',
				esc_attr( $radio_id ),
				esc_attr( $name . '_where' ),
				esc_attr( $where ),
				checked( $chosen, true, false ),
				esc_html( $choice['words'] )
			);
			// Hidden by the script, never here: without it both fields show,
			// and the choice still says which one is saved.
			printf( '<div class="mb-choice-field" data-mb-show="%s">', esc_attr( $name . '_where=' . $where ) );
			if ( 'site' === $where ) {
				printf( '<span class="mb-path"><span class="mb-path-site" aria-hidden="true">%s</span>', esc_html( untrailingslashit( home_url() ) ) );
			}
			self::input(
				$field_id,
				$choice['field'],
				$choice['value'],
				$choice['help'],
				[
					'type'            => 'text',
					'class'           => 'regular-text code',
					'spellcheck'      => 'false',
					'aria-labelledby' => $radio_id . '-label',
				] + $choice['attrs']
			);
			if ( 'site' === $where ) {
				echo '</span>';
			}
			self::help( $choice['help'], $field_id );
			echo '</div>';
		}
		echo '</fieldset>';
		self::row_close();
	}

	/**
	 * A text area.
	 *
	 * @param string $name  The field's name.
	 * @param string $label Its label.
	 * @param string $value Its value.
	 * @param string $help  What it's for, shown under it.
	 * @param int    $rows  Its height.
	 * @param string $id    Its id, for fields repeated on one page ('' to make one from the name).
	 */
	public static function textarea( string $name, string $label, string $value, string $help = '', int $rows = 4, string $id = '' ): void {
		$id = '' !== $id ? $id : self::id( $name );
		self::row_open( $label, $id );
		printf(
			'<textarea id="%1$s" name="%2$s" rows="%3$d" class="large-text"%4$s>%5$s</textarea>',
			esc_attr( $id ),
			esc_attr( $name ),
			(int) $rows,
			'' !== $help ? ' aria-describedby="' . esc_attr( $id . '-help' ) . '"' : '',
			esc_textarea( $value )
		);
		self::help( $help, $id );
		self::row_close();
	}

	/**
	 * A drop-down list.
	 *
	 * @param string                $name    The field's name.
	 * @param string                $label   Its label.
	 * @param string                $value   The chosen value.
	 * @param array<string, string> $choices Value => words.
	 * @param string                $help    What it's for, shown under it.
	 */
	public static function select( string $name, string $label, string $value, array $choices, string $help = '' ): void {
		$id = self::id( $name );
		self::row_open( $label, $id );
		printf( '<select id="%1$s" name="%2$s"%3$s>', esc_attr( $id ), esc_attr( $name ), '' !== $help ? ' aria-describedby="' . esc_attr( $id . '-help' ) . '"' : '' );
		foreach ( $choices as $key => $words ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( (string) $key ), selected( $value, (string) $key, false ), esc_html( $words ) );
		}
		echo '</select>';
		self::help( $help, $id );
		self::row_close();
	}

	/**
	 * Radio buttons, each with its own explanation.
	 *
	 * @param string                                             $name    The field's name.
	 * @param string                                             $legend  What the choice is.
	 * @param string                                             $value   The chosen value.
	 * @param array<string, array{label: string, help?: string}> $choices Value => label and help.
	 * @param string                                             $help    What it's for, shown under them.
	 */
	public static function radios( string $name, string $legend, string $value, array $choices, string $help = '' ): void {
		self::row_open( $legend, '' );
		printf( '<fieldset><legend class="screen-reader-text">%s</legend>', esc_html( $legend ) );
		foreach ( $choices as $key => $choice ) {
			$id = self::id( $name . '-' . $key );
			printf(
				'<label class="mb-choice" for="%1$s"><input type="radio" id="%1$s" name="%2$s" value="%3$s"%4$s> %5$s</label>%6$s',
				esc_attr( $id ),
				esc_attr( $name ),
				esc_attr( (string) $key ),
				checked( $value, (string) $key, false ),
				esc_html( $choice['label'] ),
				isset( $choice['help'] ) && '' !== $choice['help'] ? '<p class="description mb-choice-help">' . esc_html( $choice['help'] ) . '</p>' : ''
			);
		}
		echo '</fieldset>';
		if ( '' !== $help ) {
			printf( '<p class="description">%s</p>', esc_html( $help ) );
		}
		self::row_close();
	}

	/**
	 * Check boxes for several values of one field.
	 *
	 * @param string                $name    The field's name (without []).
	 * @param string                $legend  What the choice is.
	 * @param list<string>          $values  The ticked values.
	 * @param array<string, string> $choices Value => words.
	 * @param string                $help    What it's for, shown under them.
	 */
	public static function checkboxes( string $name, string $legend, array $values, array $choices, string $help = '' ): void {
		self::row_open( $legend, '' );
		printf( '<fieldset class="mb-check-list"><legend class="screen-reader-text">%s</legend>', esc_html( $legend ) );
		// An empty value first, so a form with nothing ticked still sends the field.
		printf( '<input type="hidden" name="%s[]" value="">', esc_attr( $name ) );
		foreach ( $choices as $key => $words ) {
			$id = self::id( $name . '-' . $key );
			printf(
				'<label class="mb-check" for="%1$s"><input type="checkbox" id="%1$s" name="%2$s[]" value="%3$s"%4$s> %5$s</label>',
				esc_attr( $id ),
				esc_attr( $name ),
				esc_attr( (string) $key ),
				checked( in_array( (string) $key, array_map( 'strval', $values ), true ), true, false ),
				esc_html( $words )
			);
		}
		echo '</fieldset>';
		if ( '' !== $help ) {
			printf( '<p class="description">%s</p>', esc_html( $help ) );
		}
		self::row_close();
	}

	/**
	 * One check box, with what ticking it does beside it.
	 *
	 * @param string $name    The field's name.
	 * @param string $label   What ticking it does.
	 * @param bool   $checked Whether it's ticked.
	 * @param string $help    More about it.
	 * @param string $heading The row's heading, if not the label.
	 */
	public static function checkbox( string $name, string $label, bool $checked, string $help = '', string $heading = '' ): void {
		$id = self::id( $name );
		self::row_open( '' !== $heading ? $heading : $label, '' );
		printf( '<input type="hidden" name="%s" value="0">', esc_attr( $name ) );
		printf(
			'<label for="%1$s"><input type="checkbox" id="%1$s" name="%2$s" value="1"%3$s> %4$s</label>',
			esc_attr( $id ),
			esc_attr( $name ),
			checked( $checked, true, false ),
			esc_html( $label )
		);
		if ( '' !== $help ) {
			printf( '<p class="description">%s</p>', esc_html( $help ) );
		}
		self::row_close();
	}

	/**
	 * A row of its own for anything else (a grid, a note): its heading and
	 * an opened cell; close it with row_close().
	 *
	 * @param string $label The row's heading.
	 * @param string $for   The id the heading labels, or '' for none.
	 */
	public static function row_open( string $label, string $for ): void {
		echo '<tr><th scope="row">';
		if ( '' !== $for ) {
			printf( '<label for="%1$s">%2$s</label>', esc_attr( $for ), esc_html( $label ) );
		} else {
			echo esc_html( $label );
		}
		echo '</th><td>';
	}

	/**
	 * Closes a row.
	 */
	public static function row_close(): void {
		echo '</td></tr>';
	}

	/**
	 * A value with a Copy button: an address, a command or a prompt, in
	 * the grey code box, wrapped to the card's width.
	 *
	 * @param string $id    The element id.
	 * @param string $value The value.
	 * @param bool   $block Whether it's several lines (a prompt).
	 */
	public static function copy_box( string $id, string $value, bool $block = false ): void {
		?>
		<div class="mb-copy<?php echo $block ? ' mb-copy-block' : ''; ?>">
			<code id="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $value ); ?></code>
			<button type="button" class="button" data-mb-copy="<?php echo esc_attr( $id ); ?>" data-mb-copied="<?php esc_attr_e( 'Copied', 'meraf-automated-blogger' ); ?>"><?php esc_html_e( 'Copy', 'meraf-automated-blogger' ); ?></button>
			<span class="mb-copy-status screen-reader-text" aria-live="polite"></span>
		</div>
		<?php
	}

	/**
	 * A notice inside the screen.
	 *
	 * @param string $message The words.
	 * @param string $kind    success, warning, error or info.
	 */
	public static function notice( string $message, string $kind = 'success' ): void {
		printf( '<div class="notice notice-%1$s inline"><p>%2$s</p></div>', esc_attr( $kind ), esc_html( $message ) );
	}

	/**
	 * A link that opens in a new tab, said so for screen readers.
	 *
	 * @param string $url   The address.
	 * @param string $label The words.
	 * @param string $class Classes.
	 */
	public static function external_link( string $url, string $label, string $class = '' ): void {
		printf(
			'<a href="%1$s"%2$s target="_blank" rel="noopener noreferrer">%3$s<span class="screen-reader-text"> %4$s</span></a>',
			esc_url( $url ),
			'' !== $class ? ' class="' . esc_attr( $class ) . '"' : '',
			esc_html( $label ),
			esc_html__( '(opens in a new tab)', 'meraf-automated-blogger' )
		);
	}

	/**
	 * A moment in the website's time zone and formats.
	 *
	 * @param int $timestamp A Unix time.
	 */
	public static function when( int $timestamp ): string {
		return MERAF_Blogger_Notify::when( $timestamp );
	}

	/**
	 * A UTC time from the database, in the website's time zone and formats.
	 *
	 * @param string $utc A time.
	 */
	public static function local_time( string $utc ): string {
		return self::when( (int) strtotime( $utc . ' UTC' ) );
	}

	/**
	 * An input element.
	 *
	 * @param string               $id    Its id.
	 * @param string               $name  Its name.
	 * @param string               $value Its value.
	 * @param string               $help  Its explanation, if any.
	 * @param array<string, mixed> $attrs More attributes.
	 */
	private static function input( string $id, string $name, string $value, string $help, array $attrs ): void {
		printf( '<input id="%1$s" name="%2$s" value="%3$s"%4$s', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ), '' !== $help ? ' aria-describedby="' . esc_attr( $id . '-help' ) . '"' : '' );
		foreach ( $attrs as $attr => $attr_value ) {
			echo ' ' . esc_attr( (string) $attr ) . '="' . esc_attr( (string) $attr_value ) . '"';
		}
		echo '>';
	}

	/**
	 * An explanation under a field.
	 *
	 * @param string $help The words.
	 * @param string $id   The field's id.
	 */
	private static function help( string $help, string $id ): void {
		if ( '' !== $help ) {
			printf( '<p class="description" id="%1$s">%2$s</p>', esc_attr( $id . '-help' ), esc_html( $help ) );
		}
	}

	/**
	 * A field's id from its name.
	 *
	 * @param string $name A field name.
	 */
	private static function id( string $name ): string {
		return 'mb-' . trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( $name ) ), '-' );
	}
}
