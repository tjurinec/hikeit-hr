<?php
/**
 * Kalkulator zarade izleta (/upravljanje/kalkulator/). Račun je u assets/kalkulator.js, postavke u inc/kalkulator-konfig.php.
 * Cijene goriva dohvaća poslužitelj (nafta.hr, robots.txt dopušta), predmemorija 24 h, zadnja uspješna vrijednost kao pričuva.
 */

function hk_kalk_konfig(): array {
	static $k;
	return $k ??= require get_theme_file_path( 'inc/kalkulator-konfig.php' );
}

/** @return array{dizel:?float,benzin:?float,osvjezeno:int,zastarjelo:bool} */
function hk_cijene_goriva(): array {
	$c = hk_kalk_konfig()['gorivo'];
	$t = get_transient( 'hk_gorivo' );
	if ( is_array( $t ) ) {
		return $t + array( 'zastarjelo' => false );
	}
	$spremljeno = get_option( 'hk_gorivo_zadnje' );
	$spremljeno = is_array( $spremljeno ) ? $spremljeno : array( 'dizel' => null, 'benzin' => null, 'osvjezeno' => 0 );
	if ( get_transient( 'hk_gorivo_greska' ) ) { // nedavno nije uspjelo: ne tuci po izvoru
		return $spremljeno + array( 'zastarjelo' => true );
	}
	$r    = wp_remote_get( $c['izvor'], array( 'timeout' => 10, 'user-agent' => 'hikeIT-kalkulator/1.0 (+https://hikeit.hr)' ) );
	$html = is_wp_error( $r ) || 200 !== wp_remote_retrieve_response_code( $r ) ? '' : wp_remote_retrieve_body( $r );
	$nova = array( 'osvjezeno' => time() );
	foreach ( $c['odjeljci'] as $vrsta => $id ) {
		$nova[ $vrsta ] = null;
		$p = strpos( $html, 'id="' . $id . '"' );
		$k = false === $p ? false : strpos( $html, '</table>', $p );
		if ( false !== $k && preg_match_all( '~<td[^>]*>\s*([\d]+,[\d]{2})\s*€~u', substr( $html, $p, $k - $p ), $m ) ) {
			$nova[ $vrsta ] = min( array_map( fn( $x ) => (float) str_replace( ',', '.', $x ), $m[1] ) );
		}
	}
	if ( $nova['dizel'] && $nova['benzin'] ) {
		set_transient( 'hk_gorivo', $nova, $c['trajanje'] );
		update_option( 'hk_gorivo_zadnje', $nova, false );
		return $nova + array( 'zastarjelo' => false );
	}
	set_transient( 'hk_gorivo_greska', 1, $c['ponovi_nakon_greske'] );
	return $spremljeno + array( 'zastarjelo' => true );
}

function hk_kalkulator(): void {
	if ( ! current_user_can( 'manage_options' ) && ! hk_moj_vodic() ) { // isti krug korisnika kao Planovi
		status_header( 403 );
		hk_html( 'Zabranjeno', '<h1>Nemate pristup</h1>', true );
		return;
	}
	$k  = hk_kalk_konfig();
	$g  = hk_cijene_goriva();
	$br = fn( $v ) => null === $v ? '' : esc_attr( number_format( (float) $v, 2, ',', '' ) );
	$o  = '<h1>Kalkulator zarade izleta</h1><form id="kalk" autocomplete="off"><div class="kalk-rn"><div>';

	$polje = function ( string $id, string $naziv, string $zadano = '', string $min = '0' ) {
		return '<label for="' . $id . '">' . esc_html( $naziv ) . '</label><input type="text" inputmode="decimal" id="' . $id . '" value="' . esc_attr( $zadano ) . '" data-min="' . esc_attr( $min ) . '">';
	};
	$korak = fn( string $id, string $naziv, string $zadano, string $min ) => '<label for="' . $id . '">' . esc_html( $naziv ) . '</label><div class="korak"><button type="button" class="sek" data-korak="-1" aria-label="Manje">−</button><input type="text" inputmode="numeric" id="' . $id . '" value="' . esc_attr( $zadano ) . '" data-min="' . $min . '"><button type="button" class="sek" data-korak="1" aria-label="Više">+</button></div>';

	$o .= $korak( 'k-gosti', 'Broj gostiju', '', '0' ) . $korak( 'k-vodici', 'Broj vodiča (ne plaćaju)', (string) $k['vodici_zadano'], '1' ) . $korak( 'k-dani', 'Broj dana izleta', '1', '1' );
	$o .= $polje( 'k-cijena', 'Cijena po gostu (€, sve uključeno)' );
	$o .= '<h2>Smještaj</h2>' . $polje( 'k-smjestaj', 'Cijena po osobi po noći (€)', '0' ) . $polje( 'k-noci', 'Broj noći (zadano dani − 1)', '0' );
	$o .= $polje( 'k-dodatno', 'Dodatni troškovi ukupno (€): osiguranje, parkiranje, ulaznice, trajekt…', '0' );
	$o .= '<h2>Gorivo (Zagreb)</h2>' . $polje( 'k-g-dizel', 'Eurodizel (€/l)', $br( $g['dizel'] ) ) . $polje( 'k-g-benzin', 'Eurosuper 95 (€/l)', $br( $g['benzin'] ) );
	if ( $g['osvjezeno'] ) {
		$o .= '<p class="mala">' . ( $g['zastarjelo'] ? 'Dohvat nije uspio, prikazana je zadnja spremljena vrijednost od ' : 'Cijene s nafta.hr, osvježeno ' ) . esc_html( wp_date( 'j. n. Y. H:i', $g['osvjezeno'] ) ) . '. Možete ih ručno prebrisati.</p>';
	} else {
		$o .= '<p class="gr">Cijene goriva nije bilo moguće dohvatiti: upišite ih ručno.</p>';
	}
	$o .= '</div><div><h2>Vozila</h2>';
	foreach ( $k['vozila'] as $vrsta => $v ) {
		$o .= '<fieldset class="vozilo" data-vrsta="' . esc_attr( $vrsta ) . '"><label class="cb"><input type="checkbox" class="uklj"> ' . esc_html( $v['naziv'] ) . '</label><div class="polja" hidden>';
		$ul = fn( $n, $t, $z, $min = '0' ) => '<label>' . esc_html( $t ) . '<input type="text" inputmode="decimal" name="' . $n . '" value="' . esc_attr( $z ) . '" data-min="' . $min . '"></label>';
		$o .= '<label>Broj vozila<span class="korak"><button type="button" class="sek" data-korak="-1" aria-label="Manje">−</button><input type="text" inputmode="numeric" name="broj" value="1" data-min="1"><button type="button" class="sek" data-korak="1" aria-label="Više">+</button></span></label>';
		$o .= $v['sjedala_uredivo'] ? $ul( 'sjedala', 'Sjedala po vozilu', (string) $v['sjedala'], '1' ) : '<input type="hidden" name="sjedala" value="' . (int) $v['sjedala'] . '">';
		$o .= $ul( 'najam', 'Najam po danu (€)', '0' ) . $ul( 'cestarine', 'Cestarine za cijeli put (€)', '0' ) . $ul( 'km', 'Prijeđeni km (cijeli put)', '' )
			. $ul( 'potrosnja', 'Potrošnja (l/100 km)', (string) $v['potrosnja'] )
			. '<label>Gorivo<select name="gorivo"><option value="dizel"' . selected( $v['gorivo'], 'dizel', false ) . '>Dizel</option><option value="benzin"' . selected( $v['gorivo'], 'benzin', false ) . '>Benzin</option></select></label>';
		$o .= '</div></fieldset>';
	}
	$o .= '</div></div><p class="mala">Hedonističke točke (ručak, degustacija) gosti plaćaju sami i nisu u izračunu.</p></form><div id="izlaz" aria-live="polite"></div>';
	$o .= '<style>.kalk-rn{display:grid;grid-template-columns:repeat(auto-fit,minmax(18rem,1fr));gap:0 2rem}.korak{display:flex;gap:.4rem}.korak input{text-align:center}.korak button{padding:.3rem .9rem;font-size:1.2rem}'
		. '.vozilo{border:1px solid var(--b2);border-radius:.8rem;margin:0 0 1rem;padding:.2rem 1rem 1rem}.vozilo .cb{margin:.6rem 0}.vozilo .polja label{font-weight:500}.vozilo .polja[hidden]{display:none}'
		. '.neispravno{outline:2px solid var(--a)}.zarada{margin:1.5rem 0 1rem;padding:1rem 1.2rem;border-radius:1rem;background:#d1fae5;color:#065f46;display:flex;justify-content:space-between;align-items:baseline;gap:1rem;flex-wrap:wrap}'
		. '.zarada b{font-size:2.2rem}.zarada.minus{background:#fee2e2;color:#b91c1c}td.br{text-align:right;white-space:nowrap}#izlaz table{margin-bottom:1rem}</style>';
	$o .= '<script>window.HK_KALK=' . wp_json_encode( array(
		'minGostiju' => $k['min_gostiju'], 'preporukaVodica' => $k['preporuka_vodica'], 'vodiciZadano' => $k['vodici_zadano'], 'vozila' => $k['vozila'],
	) ) . '</script><script src="' . esc_url( get_theme_file_uri( 'assets/kalkulator.js' ) . '?v=' . filemtime( get_theme_file_path( 'assets/kalkulator.js' ) ) ) . '"></script>';
	hk_html( 'Kalkulator zarade', $o, true );
}
