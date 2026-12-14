<?php
/** Stvara/ažurira stranice uvjeta iz bin/uvjeti-stranice.json (wp eval-file bin/uvjeti-uvoz.php). Ne dira ostale stranice. */
foreach ( json_decode( file_get_contents( __DIR__ . '/uvjeti-stranice.json' ), true ) as $slug => $s ) {
	$p  = get_page_by_path( $slug );
	$id = wp_insert_post( array( 'ID' => $p ? $p->ID : 0, 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => $slug, 'post_title' => $s['title'], 'post_content' => wp_slash( $s['content'] ) ) );
	echo ( $p ? 'ažurirano ' : 'novo ' ) . "$slug ($id)\n";
}
