<?php
/*
 * Tags filter widget for the job listing
 *
 * @package Jobus
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

if ( empty( $taxonomy ) || ! taxonomy_exists( $taxonomy ) ) {
	return;
}

$term_tags = get_terms( array(
	'taxonomy' => $taxonomy,
) );

if ( ! is_wp_error( $term_tags ) && is_array( $term_tags ) && ! empty( $term_tags ) ) {
	$initial_limit = 6; // Number of tags to show initially
	$total_tags = count($term_tags);

	?>
    <ul class="jbs-tags-wrapper jbs-tags jbs-style-none jbs-d-flex jbs-flex-wrap justify-space-between jbs-radio-filter jbs-pl-0">

		<?php
		$searched_opt = jobus_search_terms( $taxonomy );
		// jobus_search_terms encodes spaces as @space@ for meta matching; taxonomy slugs use hyphens.
		$searched_opt = array_map(
			static function ( $val ) {
				return str_replace( '@space@', '-', (string) $val );
			},
			$searched_opt
		);
		foreach ( $term_tags as $index => $term ) {
			$selected = in_array( $term->slug, $searched_opt, true ) ? ' checked' : '';
			$hidden_class = $index >= $initial_limit ? ' jbs-hide' : '';
			?>
            <li class="jbs-tag-item<?php echo esc_attr($hidden_class); ?>">
                <input type="checkbox" name="<?php echo esc_attr($taxonomy) ?>[]" value="<?php echo esc_attr( $term->slug ); ?>" <?php echo esc_attr($selected) ?>>
                <label><?php echo esc_html( $term->name ); ?></label>
            </li>
			<?php
		}
		?>
    </ul>
    <?php
    if ( $total_tags > $initial_limit ) {
        ?>
        <div class="jbs-more-btn"
             data-total="<?php echo esc_attr($total_tags); ?>"
             data-limit="<?php echo esc_attr($initial_limit); ?>">
            <i class="bi bi-plus"></i> Show More
        </div>
        <?php
    }
}
