<?php
/**
 * Prikaz: shortcodeovi koje koriste predlošci i sadržaj stranica.
 * Blok tema nema PHP predložaka, pa popisi i podaci izleta idu kroz shortcode.
 */

function hikeit_meta( int $id, string $kljuc ) {
	return get_post_meta( $id, $kljuc, true );
}

/** Postavke stranice: polja na stranici "Kontakt". */
function hikeit_postavka( string $kljuc ): string {
	$kontakt = get_page_by_path( 'kontakt' );
	return $kontakt ? (string) get_post_meta( $kontakt->ID, $kljuc, true ) : '';
}

/** "Oznaka | broj" po retku → [[oznaka, broj], …] */
function hikeit_telefoni(): array {
	$redovi = array_filter( array_map( 'trim', explode( "\n", hikeit_postavka( 'telefoni' ) ) ) );
	return array_map( function ( $r ) {
		$d = array_map( 'trim', explode( '|', $r, 2 ) );
		return count( $d ) === 2 ? $d : array( '', $d[0] );
	}, $redovi );
}

function hikeit_cijena( $c ): string {
	if ( (float) $c == 0 ) {
		return 'Promo izlet (besplatno)';
	}
	return number_format( (float) $c, floor( (float) $c ) == (float) $c ? 0 : 2, ',', '.' ) . ' €';
}

/** Datumi polaska (prvi i drugi), poredani. */
function hikeit_polasci( int $id ): array {
	$d = array_filter( array( hikeit_meta( $id, 'sljedeci_polazak' ), hikeit_meta( $id, 'drugi_polazak' ) ) );
	$d = array_map( 'strtotime', $d );
	sort( $d );
	return $d;
}

/** Izlet je već održan: svi polasci su u prošlosti (dan polaska se još računa kao nadolazeći). */
function hikeit_odrzan( int $id ): bool {
	$d = hikeit_polasci( $id );
	return $d && end( $d ) < strtotime( wp_date( 'Y-m-d' ) );
}

function hikeit_znacka_tezine( int $id ): string {
	$k = hikeit_meta( $id, 'tezina' );
	$t = hikeit_tezine();
	return isset( $t[ $k ] ) ? '<span class="hk-znacka hk-znacka--' . esc_attr( $k ) . '">' . esc_html( $t[ $k ] ) . '</span>' : '';
}

function hikeit_kartica_izleta( int $id ): string {
	$sl   = get_the_post_thumbnail( $id, 'large', array( 'loading' => 'lazy' ) );
	$cij  = hikeit_meta( $id, 'cijena' );
	$traj = (int) hikeit_meta( $id, 'trajanje_dana' );
	$max  = (int) hikeit_meta( $id, 'max_sudionika' );
	$lok  = hikeit_meta( $id, 'lokacija' );
	$o  = '<article class="hk-kartica"><a class="hk-kartica__slika" href="' . esc_url( get_permalink( $id ) ) . '">' . ( $sl ?: '<span class="hk-kartica__prazno"></span>' ) . '</a>';
	$o .= '<div class="hk-kartica__tijelo"><div class="hk-kartica__red">' . hikeit_znacka_tezine( $id );
	if ( $cij !== '' ) {
		$o .= '<strong class="hk-cijena">' . esc_html( hikeit_cijena( $cij ) ) . '</strong>' . hikeit_bazna_html( $id );
	}
	$o .= '</div><h3><a href="' . esc_url( get_permalink( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a></h3>';
	$o .= '<p>' . esc_html( get_the_excerpt( $id ) ) . '</p><p class="hk-kartica__meta">';
	$meta = array_filter( array(
		hikeit_odrzan( $id ) ? 'Održano ' . wp_date( 'j. n. Y.', max( hikeit_polasci( $id ) ) ) : '',
		$lok,
		$traj ? $traj . ( $traj === 1 ? ' dan' : ' dana' ) : '',
		$max ? 'do ' . $max . ' osoba' : '',
	) );
	$o .= esc_html( implode( ' · ', $meta ) ) . '</p></div></article>';
	return $o;
}

/** [hikeit_izleti istaknuti="1" limit="3" filter="1"] */
add_shortcode( 'hikeit_izleti', function ( $a ) {
	$a = shortcode_atts( array( 'istaknuti' => 0, 'limit' => 12, 'filter' => 0 ), $a );
	$q = sanitize_text_field( wp_unslash( $_GET['q'] ?? '' ) );
	$t = sanitize_key( $_GET['tezina'] ?? '' );
	$meta = array();
	if ( $a['istaknuti'] ) {
		$meta[] = array( 'key' => 'istaknut', 'value' => '1' );
	}
	if ( $a['filter'] && isset( hikeit_tezine()[ $t ] ) ) {
		$meta[] = array( 'key' => 'tezina', 'value' => $t );
	}
	$upit = new WP_Query( array(
		'post_type'      => 'izlet',
		'posts_per_page' => (int) $a['limit'],
		'paged'          => $a['filter'] ? max( 1, get_query_var( 'paged' ) ) : 1,
		's'              => $a['filter'] ? $q : '',
		'meta_query'     => $meta,
	) );
	$o = '';
	if ( $a['filter'] ) {
		$o .= '<form class="hk-filter" method="get"><input type="search" name="q" value="' . esc_attr( $q ) . '" placeholder="Pretražite izlete, lokacije…"><select name="tezina"><option value="">Sve težine</option>';
		foreach ( hikeit_tezine() as $k => $n ) {
			$o .= '<option value="' . esc_attr( $k ) . '"' . selected( $t, $k, false ) . '>' . esc_html( $n ) . '</option>';
		}
		$o .= '</select><button class="hk-gumb" type="submit">Traži</button></form>';
	}
	if ( ! $upit->have_posts() ) {
		return $o . '<p class="hk-prazno">' . ( $q || $t ? 'Nema rezultata za zadane uvjete.' : 'Uskoro objavljujemo nove izlete.' ) . '</p>';
	}
	$o .= '<div class="hk-mreza">';
	foreach ( $upit->posts as $p ) {
		$o .= hikeit_kartica_izleta( $p->ID );
	}
	$o .= '</div>';
	if ( $a['filter'] && $upit->max_num_pages > 1 ) {
		$o .= '<nav class="hk-stranicenje">' . paginate_links( array( 'total' => $upit->max_num_pages, 'current' => max( 1, get_query_var( 'paged' ) ) ) ) . '</nav>';
	}
	wp_reset_postdata();
	return $o;
} );

/** Podaci i poziv na rezervaciju na stranici izleta. */
add_shortcode( 'hikeit_izlet_podaci', function () {
	$id = get_the_ID();
	if ( ! $id ) {
		return '';
	}
	// Prošli polasci se skrivaju; za održan izlet ostaje zadnji datum.
	$svi     = hikeit_polasci( $id );
	$polasci = hikeit_odrzan( $id ) ? array_slice( $svi, -1 ) : array_filter( $svi, fn( $t ) => $t >= strtotime( wp_date( 'Y-m-d' ) ) );
	$redovi  = array(
		'Trajanje'        => ( $n = (int) hikeit_meta( $id, 'trajanje_dana' ) ) ? $n . ( $n === 1 ? ' dan' : ' dana' ) : '',
		'Najviše osoba'   => hikeit_meta( $id, 'max_sudionika' ),
		'Lokacija'        => hikeit_meta( $id, 'lokacija' ),
		'Polazište'       => hikeit_meta( $id, 'polaziste' ),
		( hikeit_odrzan( $id ) ? 'Održano' : ( count( $polasci ) > 1 ? 'Polasci' : 'Sljedeći polazak' ) ) => implode( ', ', array_map( fn( $t ) => wp_date( 'j. n. Y.', $t ), $polasci ) ),
	);
	$cij = hikeit_meta( $id, 'cijena' );
	$o   = '<aside class="hk-podaci">';
	if ( $cij !== '' ) {
		$o .= '<div class="hk-podaci__cijena">' . esc_html( hikeit_cijena( $cij ) ) . ( (float) $cij == 0 ? '' : '<small> po osobi</small>' ) . hikeit_bazna_html( $id ) . '</div>';
	}
	$o .= hikeit_znacka_tezine( $id ) . '<dl>';
	foreach ( array_filter( $redovi ) as $k => $v ) {
		$o .= '<dt>' . esc_html( $k ) . '</dt><dd>' . esc_html( $v ) . '</dd>';
	}
	$o .= '</dl><a class="hk-gumb" href="' . esc_url( add_query_arg( 'rezervacija', rawurlencode( get_the_title( $id ) ), home_url( '/kontakt/' ) ) ) . '">' . ( hikeit_odrzan( $id ) ? 'Zanima vas sličan izlet? Javite nam se' : 'Pošaljite upit za rezervaciju' ) . '</a>';
	if ( ! hikeit_odrzan( $id ) ) { // predugovorni dio: plaćanje i otkaz, uz poveznice na uvjete
		$dana = (int) hikeit_meta( $id, 'trajanje_dana' );
		$o   .= '<p class="hk-uvjeti"><small><strong>Plaćanje:</strong> ' . ( $dana >= 3 ? 'akontacija 30 % pri rezervaciji, ostatak 7 dana prije polaska' : 'u cijelosti pri rezervaciji' )
			. '. Djeca do 12 godina 70 % cijene (osim na sniženim izletima). Otkaz: ' . ( $dana >= 2 ? 'od 10 % (30+ dana prije) do 100 % (0–7 dana prije)' : '10 % više od 72 sata prije, 100 % unutar 72 sata' ) . '. '
			. '<a href="' . esc_url( home_url( '/opci-uvjeti-putovanja/' ) ) . '">Opći uvjeti</a> · <a href="' . esc_url( home_url( '/predugovorne-informacije/' ) ) . '">Predugovorne informacije</a> · '
			. '<a href="' . esc_url( home_url( '/putno-osiguranje/' ) ) . '">Putno osiguranje</a> · <a href="' . esc_url( home_url( '/izjava-sudionika/' ) ) . '">Izjava sudionika</a></small></p>';
	}
	if ( $vodici = hikeit_vodici_izleta( $id ) ) {
		$o .= '<div class="hk-podaci__vodic"><strong>' . ( count( $vodici ) > 1 ? 'Vaši vodiči' : 'Vaš vodič' ) . '</strong>';
		foreach ( $vodici as $v ) {
			$av = $v['id'] ? (int) get_post_meta( $v['id'], 'avatar', true ) : 0;
			$sl = $av ? wp_get_attachment_image( $av, 'thumbnail', false, array( 'class' => 'hk-avatar', 'alt' => '' ) ) : ( $v['id'] ? get_the_post_thumbnail( $v['id'], 'thumbnail', array( 'class' => 'hk-avatar', 'alt' => '' ) ) : '' );
			$o .= '<div class="hk-vodic-red">' . ( $sl ?: '<span class="hk-avatar hk-avatar--inicijal" aria-hidden="true">' . esc_html( mb_substr( $v['ime'], 0, 1 ) ) . '</span>' )
				. '<span>' . esc_html( $v['ime'] ) . ( $v['spec'] ? '<small>' . esc_html( $v['spec'] ) . '</small>' : '' ) . '</span></div>';
		}
		$o .= '</div>';
	}
	return $o . '</aside>';
} );

/** Vodiči izleta: meta `vodici` (JSON; broj = ID vodiča, tekst = upisano ime), uz rezervu na staro polje `vodic`. [['ime'=>…, 'spec'=>…], …] */
function hikeit_vodici_izleta( int $id ): array {
	$stavke = json_decode( (string) get_post_meta( $id, 'vodici', true ), true );
	if ( ! is_array( $stavke ) ) {
		$stavke = ( $v = (int) get_post_meta( $id, 'vodic', true ) ) ? array( $v ) : array();
	}
	$izlaz = array();
	foreach ( $stavke as $s ) {
		if ( is_int( $s ) || ctype_digit( (string) $s ) ) {
			if ( 'vodic' === get_post_type( (int) $s ) ) {
				$izlaz[] = array( 'ime' => get_the_title( (int) $s ), 'spec' => (string) get_post_meta( (int) $s, 'specijalizacija', true ), 'id' => (int) $s );
			}
		} elseif ( '' !== trim( (string) $s ) ) {
			$izlaz[] = array( 'ime' => (string) $s, 'spec' => '', 'id' => 0 );
		}
	}
	return $izlaz;
}

/** Tim na stranici "O nama". */
add_shortcode( 'hikeit_vodici', function () {
	$vodici = get_posts( array( 'post_type' => 'vodic', 'numberposts' => -1, 'orderby' => 'menu_order title', 'order' => 'ASC' ) );
	if ( ! $vodici ) {
		return '<p class="hk-prazno">Vodiči će uskoro biti predstavljeni.</p>';
	}
	$o = '<div class="hk-mreza hk-mreza--2">';
	foreach ( $vodici as $v ) {
		$o .= '<article class="hk-kartica hk-vodic"><div class="hk-kartica__slika">' . ( get_the_post_thumbnail( $v->ID, 'large', array( 'loading' => 'lazy' ) ) ?: '<span class="hk-kartica__prazno"></span>' ) . '</div>';
		$o .= '<div class="hk-kartica__tijelo"><h3>' . esc_html( $v->post_title ) . '</h3>';
		if ( $s = hikeit_meta( $v->ID, 'specijalizacija' ) ) {
			$o .= '<p class="hk-vodic__spec">' . esc_html( $s ) . '</p>';
		}
		$o .= wpautop( esc_html( wp_strip_all_tags( $v->post_content ) ) );
		if ( $kv = array_filter( array_map( 'trim', explode( "\n", (string) hikeit_meta( $v->ID, 'kvalifikacije' ) ) ) ) ) {
			$o .= '<ul class="hk-vodic__kv"><li>' . implode( '</li><li>', array_map( 'esc_html', $kv ) ) . '</li></ul>';
		}
		$o .= '</div></article>';
	}
	return $o . '</div>';
} );

/** Popis galerija s numeriranim stranicama (/galerija/page/2/). */
add_shortcode( 'hikeit_galerije', function () {
	$str = max( 1, get_query_var( 'paged' ) );
	$q   = new WP_Query( array(
		'post_type'      => 'galerija',
		'posts_per_page' => 6,
		'paged'          => $str,
		'orderby'        => array( 'menu_order' => 'ASC', 'date' => 'DESC' ),
	) );
	if ( ! $q->have_posts() ) {
		return '<p class="hk-prazno">Galerije će uskoro biti objavljene.</p>';
	}
	$o = '<div class="hk-mreza">';
	foreach ( $q->posts as $g ) {
		$br = substr_count( $g->post_content, '<!-- wp:image' );
		$o .= '<article class="hk-kartica"><a class="hk-kartica__slika" href="' . esc_url( get_permalink( $g ) ) . '">' . ( get_the_post_thumbnail( $g->ID, 'large', array( 'loading' => 'lazy' ) ) ?: '<span class="hk-kartica__prazno"></span>' ) . '</a>';
		$o .= '<div class="hk-kartica__tijelo"><h3><a href="' . esc_url( get_permalink( $g ) ) . '">' . esc_html( $g->post_title ) . '</a></h3>';
		$o .= '<p class="hk-kartica__meta">' . ( $br ? esc_html( $br . ' fotografija' ) : '' ) . '</p></div></article>';
	}
	$o .= '</div>';
	if ( $q->max_num_pages > 1 ) {
		$o .= '<nav class="hk-stranicenje">' . paginate_links( array( 'total' => $q->max_num_pages, 'current' => $str ) ) . '</nav>';
	}
	wp_reset_postdata();
	return $o;
} );

add_shortcode( 'hikeit_galerija_uvod', fn() => wpautop( esc_html( hikeit_postavka( 'galerija_uvod' ) ) ) );

add_shortcode( 'hikeit_galerija_link', function () {
	$l = hikeit_meta( get_the_ID(), 'vanjski_link' );
	return $l ? '<p><a class="hk-gumb" href="' . esc_url( $l ) . '" target="_blank" rel="noopener">Pogledajte sve fotografije ↗</a></p>' : '';
} );

/** Kontakt podaci: stranica Kontakt. */
add_shortcode( 'hikeit_postavke', function () {
	$s = fn( $k ) => hikeit_postavka( $k );
	$o = '<div class="hk-kontakt">';
	if ( $e = ( HIKEIT_DEV && $s( 'email_razvoj' ) ? $s( 'email_razvoj' ) : $s( 'email' ) ) ) {
		$o .= '<p><small>E-mail</small><br><a href="mailto:' . esc_attr( $e ) . '">' . esc_html( $e ) . '</a></p>';
	}
	if ( $tel = hikeit_telefoni() ) {
		$o .= '<p><small>Telefon / WhatsApp</small>';
		foreach ( $tel as [ $oz, $br ] ) {
			$o .= '<br><a href="tel:' . esc_attr( preg_replace( '/[^+\d]/', '', $br ) ) . '">' . esc_html( $br ) . '</a>' . ( $oz ? ' <small>(' . esc_html( $oz ) . ')</small>' : '' );
		}
		$o .= '</p>';
	}
	$napomena = fn( $k ) => ! HIKEIT_DEV && $s( $k ) ? '<br><small>' . esc_html( $s( $k ) ) . '</small>' : '';
	if ( $l = $s( 'lokacija' ) ) {
		$o .= '<p><small>Lokacija</small><br>' . esc_html( $l ) . $napomena( 'lokacija_napomena' ) . '</p>';
	}
	if ( ! HIKEIT_DEV && $r = $s( 'radno_vrijeme' ) ) {
		$o .= '<p><small>Radno vrijeme</small><br>' . nl2br( esc_html( $r ) ) . $napomena( 'radno_vrijeme_napomena' ) . '</p>';
	}
	$ikone = array( // 24x24, boja prati tekst (currentColor)
		'instagram' => '<rect x="3" y="3" width="18" height="18" rx="5" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="12" r="4.2" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="17.3" cy="6.7" r="1.2" fill="currentColor"/>',
		'facebook'  => '<path fill="currentColor" d="M9.1 23.7v-8H6.6v-3.7h2.5v-1.6c0-4.1 1.8-6 5.9-6 .4 0 .95.04 1.5.1a8.7 8.7 0 0 1 1.1.2v3.3a8.6 8.6 0 0 0-.65-.04h-.73c-.7 0-1.26.1-1.68.3a1.7 1.7 0 0 0-.68.62c-.26.42-.37 1-.37 1.75V12h3.92l-.39 2.1-.29 1.56h-3.25v8.25C19.4 23.2 24 18.2 24 12.04c0-6.63-5.37-12-12-12s-12 5.37-12 12c0 5.63 3.87 10.35 9.1 11.65Z"/>',
		'linkedin'  => '<rect x="3" y="3" width="18" height="18" rx="3" fill="none" stroke="currentColor" stroke-width="2"/><rect x="6.6" y="10" width="2.4" height="7.4" fill="currentColor"/><circle cx="7.8" cy="7.3" r="1.4" fill="currentColor"/><path fill="currentColor" d="M11 10h2.3v1c.5-.8 1.4-1.2 2.5-1.2 2 0 2.9 1.2 2.9 3.4v4.2h-2.4v-3.8c0-1-.4-1.6-1.3-1.6s-1.6.6-1.6 1.7v3.7H11z"/>',
	);
	foreach ( array( 'instagram' => 'Instagram', 'facebook' => 'Facebook', 'linkedin' => 'LinkedIn' ) as $k => $n ) {
		if ( ( 'linkedin' === $k ) === HIKEIT_DEV && $u = $s( $k ) ) { // dev: samo LinkedIn; planinarska stranica: samo Instagram i Facebook
			$o .= '<a class="hk-mreza-link" href="' . esc_url( $u ) . '" target="_blank" rel="noopener" aria-label="' . $n . '" title="' . $n . '"><svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true">' . $ikone[ $k ] . '</svg></a> ';
		}
	}
	return $o . '</div>';
} );

/** Podnožje: isti kontakt podaci na obje domene, različita navigacija. */
add_shortcode( 'hikeit_podnozje', function () {
	$veze = HIKEIT_DEV
		? array( '/usluge/' => 'Usluge', '/reference/' => 'Reference', '/o-meni/' => 'Tko smo', '/kontakt/' => 'Kontakt', '/cjenik-usluga.csv' => 'Cjenik usluga' )
		: array( '/izleti/' => 'Izleti', '/galerija/' => 'Galerija', '/blog/' => 'Blog', '/o-nama/' => 'O nama', '/kontakt/' => 'Kontakt', '/cjenik-usluga.csv' => 'Cjenik usluga' );
	$putnici = HIKEIT_DEV ? array() : array( '/osnovne-informacije/' => 'Osnovne informacije', '/opci-uvjeti-putovanja/' => 'Uvjeti putovanja', '/predugovorne-informacije/' => 'Predugovorne informacije', '/putno-osiguranje/' => 'Putno osiguranje', '/izjava-sudionika/' => 'Izjava sudionika' );
	$o = '<div class="hk-podnozje"><div><strong class="hk-podnozje__marka">' . ( HIKEIT_DEV ? 'hikeit.dev' : 'hikeIT.hr' ) . '</strong>';
	$o .= '<p>' . ( HIKEIT_DEV ? 'Web stranice i programska rješenja po mjeri.' : 'Planinski i turistički izleti po mjeri: sigurno, odgovorno i nezaboravno.' ) . '</p></div>';
	$o .= '<nav><strong>Navigacija</strong><ul>';
	foreach ( $veze as $u => $n ) {
		$o .= '<li><a href="' . esc_url( str_starts_with( $u, 'http' ) ? $u : home_url( $u ) ) . '">' . esc_html( $n ) . '</a></li>';
	}
	$o .= '</ul></nav>';
	if ( $putnici ) {
		$o .= '<nav><strong>Za putnike</strong><ul>';
		foreach ( $putnici as $u => $n ) {
			$o .= '<li><a href="' . esc_url( home_url( $u ) ) . '">' . esc_html( $n ) . '</a></li>';
		}
		$o .= '</ul></nav>';
	}
	$o .= '<div><strong>Kontakt</strong>' . do_shortcode( '[hikeit_postavke]' ) . '</div></div>';
	$police = HIKEIT_DEV ? '' : implode( '<br>', array(
		'<strong>Jamčevina (osiguranje od insolventnosti):</strong> Croatia osiguranje, polica 298625000408, 17. 11. 2026. – 17. 11. 2027.',
		'<strong>Osiguranje profesionalne odgovornosti:</strong> Croatia osiguranje, polica 078620141301, 12. 11. 2026. – 12. 11. 2027.',
		'<strong>Osiguranje od nezgode turista i izletnika:</strong> Generali, polica P41N-1027200994, 14. 11. 2026. – 14. 11. 2027.',
	) ) . '<br><br>';
	$o .= '<p class="hk-podnozje__kraj">' . $police . 'hikeIT, obrt za usluge, vl. Tomislav Jurinec · Rakitje, Rakitska cesta 116 · OIB 34480527423 · MB obrta 99389959<br>© ' . gmdate( 'Y' ) . ' hikeIT · Sva prava pridržana.</p>';
	return $o;
} );

/** Reference (hikeit.dev). Bez objavljenih referenci ne ispisuje ništa, ni naslov. */
add_shortcode( 'hikeit_reference', function ( $a ) {
	$a = shortcode_atts( array( 'limit' => 6, 'naslov' => 1, 'prazno' => '' ), $a );
	$r = get_posts( array( 'post_type' => 'referenca', 'numberposts' => (int) $a['limit'], 'orderby' => 'menu_order date', 'order' => 'ASC' ) );
	if ( ! $r ) {
		return $a['prazno'] ? '<p class="hk-prazno">' . esc_html( $a['prazno'] ) . '</p>' : '';
	}
	$o = ( $a['naslov'] ? '<div class="hk-sekcija-naslov"><p class="hk-oznaka">REFERENCE</p><h2>Što smo napravili</h2></div>' : '' ) . '<div class="hk-mreza">';
	foreach ( $r as $p ) {
		$url  = hikeit_meta( $p->ID, 'adresa' );
		$sl   = get_the_post_thumbnail( $p->ID, 'large', array( 'loading' => 'lazy' ) ) ?: '<span class="hk-kartica__prazno"></span>';
		if ( ( $f = get_attached_file( get_post_thumbnail_id( $p->ID ) ) ) && is_file( $f ) ) { // nova snimka istog imena ne smije ostati u kešu preglednika
			$sl = preg_replace( '~(/uploads/[^\s"]+?\.(?:jpe?g|png|webp))~i', '$1?v=' . filemtime( $f ), $sl );
		}
		$o   .= '<article class="hk-kartica hk-referenca">' . ( $url ? '<a class="hk-kartica__slika" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . $sl . '</a>' : '<div class="hk-kartica__slika">' . $sl . '</div>' );
		$o   .= '<div class="hk-kartica__tijelo"><h3>' . esc_html( $p->post_title ) . '</h3><p>' . esc_html( $p->post_excerpt ) . '</p>';
		if ( $t = hikeit_meta( $p->ID, 'tehnologije' ) ) {
			$o .= '<p class="hk-kartica__meta">' . esc_html( $t ) . '</p>';
		}
		$o .= ( $url ? '<p><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">Pogledajte stranicu ↗</a></p>' : '' ) . '</div></article>';
	}
	return $o . '</div>';
} );

/** Kontakt forma ovisi o dijelu stranice (agencija / razvoj). */
add_shortcode( 'hikeit_kontakt_forma', fn() => do_shortcode( HIKEIT_DEV ? '[contact-form-7 title="Kontakt razvoj"]' : '[contact-form-7 title="Kontakt"]' ) );

/** Strukturirani podaci o osobi (Google) na stranici "Tko smo". */
add_action( 'wp_head', function () {
	if ( ! is_page( 'o-meni' ) ) {
		return;
	}
	$sameas = array_values( array_filter( array( hikeit_postavka( 'linkedin' ) ) ) );
	echo '<script type="application/ld+json">' . wp_json_encode( array(
		'@context' => 'https://schema.org',
		'@type'    => 'Person',
		'name'     => 'Tomislav Jurinec',
		'jobTitle' => 'Programer, izrada web stranica i aplikacija',
		'url'      => home_url( '/o-meni/' ),
		'sameAs'   => $sameas,
	), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "</script>\n";
} );

/** Gumb "Pošaljite upit za rezervaciju" vodi na /kontakt/?rezervacija=Naziv; poruka je tada unaprijed ispunjena. */
add_filter( 'wpcf7_form_tag', function ( $tag ) {
	if ( 'poruka' === $tag['name'] && ! empty( $_GET['rezervacija'] ) ) {
		$tag['values'] = array( 'Želim se prijaviti na izlet „' . sanitize_text_field( wp_unslash( $_GET['rezervacija'] ) ) . '”. Molim vas za slobodne termine i detalje.' );
	}
	return $tag;
} );

/** Kontakt dijele obje domene; na hikeit.dev hero ima kod u pozadini (kao ostale stranice razvoja), a ne planinsku fotografiju. */
add_filter( 'render_block', function ( $html, $blok ) {
	if ( ! HIKEIT_DEV || 'core/cover' !== $blok['blockName'] || ! is_page( 'kontakt' ) ) {
		return $html;
	}
	$kod = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => '_hikeit_izvor', 'meta_value' => 'datoteka:kod-java.jpg' ) );
	if ( ! $kod ) {
		return $html;
	}
	$img = wp_get_attachment_image( $kod[0], 'full', false, array( 'class' => 'wp-block-cover__image-background wp-image-' . $kod[0], 'alt' => '', 'data-object-fit' => 'cover' ) );
	$html = preg_replace( '~<img[^>]*wp-block-cover__image-background[^>]*>~', $img, $html, 1 );
	return str_replace( 'has-background-dim-65', 'has-background-dim-35', $html );
}, 10, 2 );

/**
 * Glatka linija kroz točke (Catmull-Rom → Bézier). Greben ne ide u pravcima.
 *
 * @param array $pts Niz [x, y] u koordinatama crteža.
 */
function hikeit_smooth_path( array $pts ) {
	$n = count( $pts );
	if ( $n < 2 ) {
		return '';
	}

	$d = sprintf( 'M %.1f %.1f', $pts[0][0], $pts[0][1] );
	for ( $i = 0; $i < $n - 1; $i++ ) {
		$p0 = $pts[ max( 0, $i - 1 ) ];
		$p1 = $pts[ $i ];
		$p2 = $pts[ $i + 1 ];
		$p3 = $pts[ min( $n - 1, $i + 2 ) ];

		$d .= sprintf(
			' C %.1f %.1f, %.1f %.1f, %.1f %.1f',
			$p1[0] + ( $p2[0] - $p0[0] ) / 6,
			$p1[1] + ( $p2[1] - $p0[1] ) / 6,
			$p2[0] - ( $p3[0] - $p1[0] ) / 6,
			$p2[1] - ( $p3[1] - $p1[1] ) / 6,
			$p2[0],
			$p2[1]
		);
	}
	return $d;
}

/**
 * Visinski profil kao SVG.
 *
 * @param array $track Točke [lat, lon, visina, prijeđeno].
 * @param array $args  w, h, pad, peak (istakni vrh), labels (osi s metrima).
 */
function hikeit_profil_svg( array $track, array $args = array() ) {
	$a = wp_parse_args( $args, array(
		'w'      => 640,
		'h'      => 180,
		'pad'    => 6,
		'peak'   => false,
		'labels' => false,
		'class'  => 'hk-profil',
	) );

	$eles = array_values( array_filter( array_column( $track, 2 ), function ( $e ) {
		return null !== $e; } ) );
	if ( count( $eles ) < 2 ) {
		return '';
	}

	$min   = min( $eles );
	$max   = max( $eles );
	$raspon = max( 1, $max - $min );
	$total = (float) end( $track )[3];
	if ( $total <= 0 ) {
		return '';
	}

	// Kad se ispisuju oznake, ostavi im mjesta lijevo i dolje.
	$ml  = $a['labels'] ? 34 : $a['pad'];
	$mb  = $a['labels'] ? 18 : $a['pad'];
	$pad = $a['pad'];

	$pts = array();
	foreach ( $track as $p ) {
		if ( null === $p[2] ) {
			continue;
		}
		$pts[] = array(
			$ml + ( $p[3] / $total ) * ( $a['w'] - $ml - $pad ),
			$a['h'] - $mb - ( ( $p[2] - $min ) / $raspon ) * ( $a['h'] - $mb - $pad ),
		);
	}

	$d   = hikeit_smooth_path( $pts );
	$fill = sprintf( '%s L %.1f %.1f L %.1f %.1f Z', $d, $a['w'] - $pad, $a['h'] - $mb, $ml, $a['h'] - $mb );

	$svg  = sprintf(
		'<svg class="%s" viewBox="0 0 %d %d" preserveAspectRatio="none" role="img" aria-label="%s">',
		esc_attr( $a['class'] ),
		$a['w'],
		$a['h'],
		esc_attr( sprintf(
			'Visinski profil staze: od %1$d do %2$d metara, %3$s km',
			$min,
			$max,
			number_format_i18n( $total / 1000, 1 )
		) )
	);

	if ( $a['labels'] ) {
		// Vodilice na najnižoj i najvišoj visini — svaka oznaka imenuje visinu koju crtež doista doseže.
		foreach ( array( $min, $max ) as $v ) {
			$y = $a['h'] - $mb - ( ( $v - $min ) / $raspon ) * ( $a['h'] - $mb - $pad );
			$svg .= sprintf(
				'<line x1="%d" y1="%.1f" x2="%d" y2="%.1f" class="hk-os"/>'
				. '<text x="%d" y="%.1f" class="hk-oznaka-os" text-anchor="end">%d</text>',
				$ml, $y, $a['w'] - $pad, $y,
				$ml - 6, $y + 3.5, $v
			);
		}
		$svg .= sprintf(
			'<text x="%d" y="%d" class="hk-oznaka-os">0</text>'
			. '<text x="%d" y="%d" class="hk-oznaka-os" text-anchor="end">%s km</text>',
			$ml, $a['h'] - 4,
			$a['w'] - $pad, $a['h'] - 4,
			number_format_i18n( $total / 1000, 1 )
		);
	}

	$svg .= sprintf( '<path d="%s" class="hk-profil-ploha"/>', esc_attr( $fill ) );
	$svg .= sprintf( '<path d="%s" class="hk-profil-crta"/>', esc_attr( $d ) );

	if ( $a['peak'] ) {
		$i = array_search( $max, array_column( $track, 2 ), true );
		if ( false !== $i ) {
			$svg .= sprintf(
				'<circle cx="%.1f" cy="%.1f" r="4" class="hk-vrh"/>',
				$ml + ( $track[ $i ][3] / $total ) * ( $a['w'] - $ml - $pad ),
				$a['h'] - $mb - ( ( $max - $min ) / $raspon ) * ( $a['h'] - $mb - $pad )
			);
		}
	}

	return $svg . '</svg>';
}

/** Spremljeni trag izleta: točke [lat, lon, visina, prijeđeno]. */
function hikeit_track( int $id ): array {
	$t = json_decode( (string) get_post_meta( $id, '_izlet_track', true ), true );
	return is_array( $t ) && count( $t ) > 1 ? $t : array();
}

/** Staza izleta: brojke iz GPX-a, visinski profil, karta i preuzimanje. Ništa ako GPX nije dodan. */
add_shortcode( 'hikeit_izlet_staza', function () {
	$id    = get_the_ID();
	$track = $id ? hikeit_track( $id ) : array();
	if ( ! $track ) {
		return '';
	}
	wp_enqueue_style( 'leaflet', get_theme_file_uri( 'assets/leaflet/leaflet.css' ), array(), '1.9.4' );
	wp_enqueue_script( 'leaflet', get_theme_file_uri( 'assets/leaflet/leaflet.js' ), array(), '1.9.4', true );
	wp_enqueue_script( 'hikeit-staza', get_theme_file_uri( 'assets/staza.js' ), array( 'leaflet' ), filemtime( get_theme_file_path( 'assets/staza.js' ) ), true );

	$brojke = array(
		'Duljina' => array( get_post_meta( $id, '_izlet_gpx_duljina', true ), 'km' ),
		'Uspon'   => array( get_post_meta( $id, '_izlet_gpx_uspon', true ), 'm' ),
		'Spust'   => array( get_post_meta( $id, '_izlet_gpx_spust', true ), 'm' ),
	);
	$o = '<section class="hk-staza"><h3>Staza</h3><dl class="hk-brojke">';
	foreach ( $brojke as $n => [ $v, $j ] ) {
		if ( '' !== (string) $v ) {
			$o .= '<div><dt>' . esc_html( $n ) . '</dt><dd>' . esc_html( number_format_i18n( (float) $v, 'km' === $j ? 1 : 0 ) ) . ' ' . $j . '</dd></div>';
		}
	}
	$o .= '</dl><figure class="hk-profil-okvir"><figcaption>Visinski profil</figcaption>'
		. hikeit_profil_svg( $track, array( 'w' => 320, 'h' => 150, 'peak' => true, 'labels' => true ) ) . '</figure>' . '<div class="hk-karta" data-track="' . esc_attr( wp_json_encode( array_map( fn( $p ) => array( $p[0], $p[1] ), $track ) ) ) . '" data-bounds="' . esc_attr( (string) get_post_meta( $id, '_izlet_bounds', true ) ) . '"></div>';
	if ( ( $g = (int) get_post_meta( $id, '_izlet_gpx_id', true ) ) && ( $u = wp_get_attachment_url( $g ) ) ) {
		$o .= '<p><a class="hk-gumb" href="' . esc_url( $u ) . '" download>Preuzmi GPX</a></p>';
	}
	return $o . '</section>';
} );

/** Za formu u upravljanju: [['id'=>ID ili 0, 'ime'=>…], …]. */
function hikeit_vodici_za_formu( int $id ): array {
	$stavke = json_decode( (string) get_post_meta( $id, 'vodici', true ), true );
	if ( ! is_array( $stavke ) ) {
		$stavke = ( $v = (int) get_post_meta( $id, 'vodic', true ) ) ? array( $v ) : array();
	}
	return array_map( fn( $s ) => ( is_int( $s ) || ctype_digit( (string) $s ) ) ? array( 'id' => (int) $s, 'ime' => get_the_title( (int) $s ) ) : array( 'id' => 0, 'ime' => (string) $s ), $stavke );
}
