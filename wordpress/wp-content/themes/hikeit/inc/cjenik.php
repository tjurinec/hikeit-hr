<?php
/**
 * Cjenik usluga i bazna cijena (Pravilnik o načinu objave cjenika proizvoda i
 * Pravilnik o isticanju bazne cijene proizvoda, NN 132/2026, na snazi od 17. 11. 2026.).
 *
 * - Bazna cijena izleta = cijena kad je prvi put objavljen (meta _bazna_cijena, nikad se ne mijenja).
 * - Cjenik: /cjenik-usluga.csv (UTF-8, ;). Svaka promjena sprema se u uploads/cjenik/ pod propisanim
 *   imenom i čuva 15 dana; na istoj adresi uvijek je važeći cjenik.
 */

const HK_CJENIK_URL = '/cjenik-usluga.csv';
const HK_MATICNI_BROJ = '99389959'; // MB obrta, isti kao u podnožju

/** Bazna cijena izleta; ako još nije zabilježena, uzima trenutnu cijenu. */
function hikeit_bazna_cijena( int $id ): string {
	$b = get_post_meta( $id, '_bazna_cijena', true );
	if ( '' === $b ) {
		$b = (string) get_post_meta( $id, 'cijena', true );
		if ( '' !== $b && 'publish' === get_post_status( $id ) ) {
			update_post_meta( $id, '_bazna_cijena', $b );
		}
	}
	return $b;
}

/** Oznaka uz cijenu na stranici: "Bazna cijena: X". */
function hikeit_bazna_html( int $id ): string {
	$b = hikeit_bazna_cijena( $id );
	return ( '' === $b || (float) $b == 0 ) ? '' : '<small class="hk-bazna">Bazna cijena: ' . esc_html( hikeit_cijena( $b ) ) . '</small>';
}

/** Usluge razvoja (hikeit.dev): [naziv, cijena, bazna]. Bazna = cijena pri prvom objavljivanju; "po dogovoru" ne ulazi. */
function hikeit_usluge_razvoj(): array {
	return array(
		array( 'Osnovna web stranica, do 3 podstranice (cijena od)', 300, 300 ),
		array( 'Jednostavna web stranica, do 5 podstranica (cijena od)', 590, 590 ),
		array( 'Web stranica s dodacima: blog, galerije, najave, upiti (cijena od)', 800, 800 ),
		array( 'Održavanje web stranice, mjesečno (cijena od)', 30, 30 ),
	);
}

/** [[naziv, cijena, bazna], …] → CSV sa zaglavljem (stupci po čl. 3. st. 3. pravilnika). */
function hikeit_cjenik_csv( array $redovi ): string {
	$o = "Naziv usluge;Maloprodajna cijena;Posebni oblik prodaje;Bazna cijena\n";
	foreach ( $redovi as [ $naziv, $cijena, $bazna ] ) {
		$cijena = (float) $cijena;
		$bazna  = (float) $bazna;
		$o     .= str_replace( array( ';', "\n", "\r" ), ' ', $naziv ) . ';' . number_format( $cijena, 2, '.', '' ) . ';' . ( $cijena < $bazna ? 'DA' : 'NE' ) . ';' . number_format( $bazna, 2, '.', '' ) . "\n";
	}
	return $o;
}

/** Ako se cjenik promijenio, sprema novu datoteku i briše arhivu stariju od 15 dana. */
function hikeit_cjenik_osvjezi(): string {
	$redovi = array();
	foreach ( get_posts( array( 'post_type' => 'izlet', 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC' ) ) as $p ) {
		$c = get_post_meta( $p->ID, 'cijena', true );
		if ( '' !== $c && (float) $c > 0 ) { // promo (besplatni) izleti nisu u cjeniku
			$redovi[] = array( html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ), $c, hikeit_bazna_cijena( $p->ID ) );
		}
	}
	$csv = hikeit_cjenik_csv( array_merge( $redovi, hikeit_usluge_razvoj() ) );
	$dir = wp_upload_dir()['basedir'] . '/cjenik/';
	wp_mkdir_p( $dir );

	$stanje = get_option( 'hk_cjenik', array() );
	if ( empty( $stanje['hash'] ) || md5( HK_MATICNI_BROJ . $csv ) !== $stanje['hash'] || ! is_file( $dir . $stanje['datoteka'] ) ) {
		$broj   = (int) ( $stanje['broj'] ?? 0 ) + 1;
		$naziv  = HK_MATICNI_BROJ . "_ZA_SVA_PRODAJNA_MJESTA_USLUGE_{$broj}_" . wp_date( 'Ymd_Hi' ) . '.csv';
		file_put_contents( $dir . $naziv, $csv );
		$stanje = array( 'hash' => md5( HK_MATICNI_BROJ . $csv ), 'broj' => $broj, 'datoteka' => $naziv );
		update_option( 'hk_cjenik', $stanje, false );
		foreach ( glob( $dir . '*.csv' ) as $f ) {
			if ( basename( $f ) !== $naziv && filemtime( $f ) < time() - 15 * DAY_IN_SECONDS ) {
				unlink( $f );
			}
		}
	}
	return $dir . $stanje['datoteka'];
}

// Prvo objavljivanje bilježi baznu cijenu; svaka promjena izleta osvježava cjenik.
add_action( 'wp_after_insert_post', function ( $id, $post ) {
	if ( 'izlet' === $post->post_type ) {
		hikeit_bazna_cijena( $id );
		hikeit_cjenik_osvjezi();
	}
}, 10, 2 );
add_action( 'transition_post_status', function ( $novi, $stari, $post ) {
	if ( 'izlet' === $post->post_type && $novi !== $stari ) {
		hikeit_cjenik_osvjezi();
	}
}, 10, 3 );

// Važeći cjenik uvijek na istoj adresi.
add_action( 'init', function () {
	if ( HK_CJENIK_URL !== strtok( $_SERVER['REQUEST_URI'] ?? '', '?' ) ) {
		return;
	}
	$f = hikeit_cjenik_osvjezi();
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: inline; filename="' . basename( $f ) . '"' );
	readfile( $f );
	exit;
} );
