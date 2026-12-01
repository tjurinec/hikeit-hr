<?php
/**
 * Planovi: Markdown dokumenti u upravljanju (/upravljanje/planovi/), samo za administratore.
 * Spremaju se u opciju hk_planovi (id => [naslov, md]); prikaz i uređivanje u pregledniku (marked + DOMPurify).
 */

function hk_planovi( string $id ): void {
	$u = fn( $d = '' ) => esc_url( home_url( "/upravljanje/planovi/$d" ) );
	$ro   = false; // vodiči smiju uređivati planove (ali ne brisati)
	$gost = ! current_user_can( 'manage_options' );
	if ( $gost && ! hk_moj_vodic() ) {
		status_header( 403 );
		hk_html( 'Zabranjeno', '<h1>Samo za administratore</h1>', true );
		return;
	}
	$svi  = (array) get_option( 'hk_planovi', array() );
	$msg  = '';
	if ( 'POST' === $_SERVER['REQUEST_METHOD'] ) {
		hk_provjeri_nonce();
		if ( $gost && 'obrisi' === ( $_POST['radnja'] ?? '' ) ) {
			wp_die( 'Plan može obrisati samo administrator.', '', 403 );
		}
		$pid = sanitize_key( $_POST['id'] ?? '' );
		if ( 'obrisi' === ( $_POST['radnja'] ?? '' ) && isset( $svi[ $pid ] ) ) {
			unset( $svi[ $pid ] );
			update_option( 'hk_planovi', $svi, false );
			wp_safe_redirect( $u() );
			exit;
		}
		$naslov = sanitize_text_field( wp_unslash( $_POST['naslov'] ?? '' ) ) ?: 'Bez naslova';
		if ( ! $pid || ! isset( $svi[ $pid ] ) ) {
			$pid = 'p' . wp_generate_password( 8, false );
		}
		$svi[ $pid ] = array( 'naslov' => $naslov, 'md' => str_replace( "\r\n", "\n", wp_unslash( $_POST['md'] ?? '' ) ), 'izmjena' => time() );
		update_option( 'hk_planovi', $svi, false );
		wp_safe_redirect( $u( $pid . '/?spremljeno=1' ) );
		exit;
	}

	if ( $ro && 'novi' === $id ) {
		wp_safe_redirect( $u() );
		exit;
	}
	if ( '' === $id ) {
		$o = '<h1>Planovi</h1><p class="mala">Markdown dokumenti, vidljivi samo administratorima i vodičima.</p>' . ( $ro ? '' : '<p><a class="gumb" href="' . $u( 'novi/' ) . '">+ Novi plan</a></p>' ) . '<table><tr><th>Naslov</th><th>Zadnja izmjena</th><th></th></tr>';
		foreach ( $svi as $k => $d ) {
			$o .= '<tr><td>' . esc_html( $d['naslov'] ) . '</td><td>' . esc_html( wp_date( 'j. n. Y. H:i', $d['izmjena'] ?? 0 ) ) . '</td><td class="ak"><a href="' . $u( "$k/" ) . '">Otvori</a></td></tr>';
		}
		hk_html( 'Planovi', $o . ( $svi ? '' : '<tr><td colspan="3">Još nema planova.</td></tr>' ) . '</table>', true );
		return;
	}

	$novi = 'novi' === $id;
	if ( ! $novi && ! isset( $svi[ $id ] ) ) {
		status_header( 404 );
		hk_html( 'Nije pronađeno', '<h1>Plan ne postoji</h1><p><a href="' . $u() . '">Natrag na planove</a></p>', true );
		return;
	}
	$d   = $novi ? array( 'naslov' => '', 'md' => "# Novi plan\n\n" ) : $svi[ $id ];
	$n   = wp_nonce_field( 'hk_panel', '_n', true, false );
	$tb  = array( 'h2' => 'H2', 'h3' => 'H3', 'b' => '<b>B</b>', 'i' => '<i>I</i>', 'code' => '&lt;/&gt;', 'ul' => '• Lista', 'ol' => '1. Lista', 'task' => '☐ Zadatak', 'quote' => '❝', 'link' => 'Poveznica', 'table' => 'Tablica', 'hr' => '―' );
	$o   = '<style>.nac{display:inline-flex;gap:.25rem;margin:.5rem 0}.nac button{padding:.3rem .9rem;font-size:.9rem}.alat{display:flex;flex-wrap:wrap;gap:.25rem;margin:.5rem 0}.alat button{padding:.2rem .6rem;font-size:.85rem}'
		. '.polja{display:grid;gap:1rem;grid-template-columns:minmax(0,1fr)}.polja.pol{grid-template-columns:repeat(2,minmax(0,1fr))}@media(max-width:800px){.polja.pol{grid-template-columns:1fr}}'
		. '#md{min-height:65vh;font:.85rem/1.6 ui-monospace,monospace;tab-size:2}#cit{border:1px solid var(--b2);border-radius:.6rem;padding:1rem 1.4rem;background:var(--p);overflow-wrap:anywhere;min-width:0}'
		. '#cit table{display:block;overflow-x:auto}#cit th,#cit td{border:1px solid var(--b2)}#cit code{background:var(--b2);padding:0 .3rem;border-radius:.2rem}#cit pre{background:var(--b2);padding:.8rem;overflow-x:auto}#cit blockquote{border-left:3px solid var(--a);margin-left:0;padding-left:1rem;color:var(--t2)}</style>'
		. '<p><a href="' . $u() . '">← Planovi</a></p>' . ( isset( $_GET['spremljeno'] ) ? '<div class="ok">Spremljeno.</div>' : '' )
		. '<form method="post" id="forma">' . $n . '<input type="hidden" name="id" value="' . esc_attr( $novi ? '' : $id ) . '">'
		. '<label for="naslov">Naslov</label><input id="naslov" name="naslov" type="text" value="' . esc_attr( $d['naslov'] ) . '"' . ( $ro ? ' readonly' : '' ) . '>'
		. '<div class="nac" role="group" aria-label="Prikaz"><button type="button" data-m="read" class="sek">Tekst</button><button type="button" data-m="split" class="sek">Podijeljeno</button><button type="button" data-m="md" class="sek">Markdown</button></div> '
		. '<label class="sek" style="display:inline-block;margin:0 0 0 .5rem;font-weight:500"><a href="#" id="dat">Otvori .md datoteku</a><input id="datoteka" type="file" accept=".md,.markdown,.txt" hidden></label>'
		. '<div class="alat" id="alat">';
	foreach ( $tb as $k => $t ) {
		$o .= '<button type="button" class="sek" data-a="' . $k . '">' . $t . '</button>';
	}
	$o .= '</div><div class="polja" id="polja"><textarea id="md" name="md" spellcheck="false"' . ( $ro ? ' readonly' : '' ) . '>' . esc_textarea( $d['md'] ) . '</textarea><article id="cit"></article></div>'
		. '<p style="margin-top:1rem">' . ( $ro ? '' : '<button>Spremi</button> ' ) . '<button type="button" class="sek" id="kopiraj">Kopiraj MD</button></p></form>';
	if ( ! $novi && ! $gost ) {
		$o .= '<form method="post" data-potvrda="Obrisati ovaj plan?" style="margin-top:2rem">' . $n . '<input type="hidden" name="id" value="' . esc_attr( $id ) . '"><input type="hidden" name="radnja" value="obrisi"><button class="opas">Obriši plan</button></form>';
	}
	$o .= '<script src="' . esc_url( get_theme_file_uri( 'assets/marked.min.js' ) ) . '"></script><script src="' . esc_url( get_theme_file_uri( 'assets/purify.min.js' ) ) . '"></script><script>' . hk_planovi_js() . '</script>';
	hk_html( $novi ? 'Novi plan' : $d['naslov'], $o, true );
}

function hk_planovi_js(): string {
	return <<<'JS'
(function(){var ed=document.getElementById('md'),out=document.getElementById('cit'),pol=document.getElementById('polja'),alat=document.getElementById('alat'),mode='read';
try{mode=localStorage.getItem('hk-plan-nacin')||'read'}catch(e){}
function render(){out.innerHTML=DOMPurify.sanitize(marked.parse(ed.value,{breaks:true,gfm:true}))}
function set(m){mode=m;try{localStorage.setItem('hk-plan-nacin',m)}catch(e){}ed.hidden=m==='read';out.hidden=m==='md';alat.hidden=m==='read';pol.classList.toggle('pol',m==='split');
document.querySelectorAll('[data-m]').forEach(function(b){b.classList.toggle('sek',b.dataset.m!==m)})}
ed.addEventListener('input',render);
function put(t){ed.focus();if(!document.execCommand('insertText',false,t)){ed.setRangeText(t,ed.selectionStart,ed.selectionEnd,'end');render()}}
function wrap(a,b,ph){var s=ed.selectionStart,e=ed.selectionEnd,sel=ed.value.slice(s,e)||ph;put(a+sel+b);ed.setSelectionRange(s+a.length,s+a.length+sel.length)}
function lines(f){var v=ed.value,s=ed.selectionStart,e=ed.selectionEnd;s=v.lastIndexOf('\n',s-1)+1;var en=v.indexOf('\n',e);if(en<0)en=v.length;ed.setSelectionRange(s,en);put(v.slice(s,en).split('\n').map(f).join('\n'))}
var A={h2:function(){lines(function(l){return '## '+l.replace(/^#+\s*/,'')})},h3:function(){lines(function(l){return '### '+l.replace(/^#+\s*/,'')})},
b:function(){wrap('**','**','tekst')},i:function(){wrap('*','*','tekst')},code:function(){wrap('`','`','kod')},
ul:function(){lines(function(l){return '- '+l.replace(/^[-*]\s+/,'')})},ol:function(){var n=0;lines(function(l){return (++n)+'. '+l.replace(/^\d+\.\s+/,'')})},
task:function(){lines(function(l){return '- [ ] '+l.replace(/^[-*]\s+(\[.\]\s+)?/,'')})},quote:function(){lines(function(l){return '> '+l.replace(/^>\s?/,'')})},
link:function(){var s=ed.selectionStart,sel=ed.value.slice(s,ed.selectionEnd)||'tekst';put('['+sel+'](https://)')},
table:function(){put('\n| Stupac 1 | Stupac 2 |\n|---|---|\n| a | b |\n')},hr:function(){put('\n\n---\n\n')}};
alat.onclick=function(e){var b=e.target.closest('button');if(b&&A[b.dataset.a])A[b.dataset.a]()};
document.querySelectorAll('[data-m]').forEach(function(b){b.onclick=function(){set(b.dataset.m)}});
ed.addEventListener('keydown',function(e){if((e.ctrlKey||e.metaKey)&&e.key==='b'){e.preventDefault();A.b()}if((e.ctrlKey||e.metaKey)&&e.key==='i'){e.preventDefault();A.i()}});
document.getElementById('dat').onclick=function(e){e.preventDefault();document.getElementById('datoteka').click()};
document.getElementById('datoteka').onchange=function(e){var f=e.target.files[0];if(!f)return;var r=new FileReader();r.onload=function(){ed.value=r.result;render();var n=document.getElementById('naslov');if(!n.value)n.value=f.name.replace(/\.(md|markdown|txt)$/i,'')};r.readAsText(f)};
document.getElementById('kopiraj').onclick=function(){var b=this;(navigator.clipboard?navigator.clipboard.writeText(ed.value):Promise.reject()).then(function(){b.textContent='Kopirano'},function(){ed.hidden=false;ed.select();b.textContent='Označeno'});setTimeout(function(){b.textContent='Kopiraj MD'},2000)};
var f=document.getElementById('forma');f.addEventListener('submit',function(){window.onbeforeunload=null});
render();set(mode)})();
JS;
}

/** Pregled neobjavljenog izleta kao da je objavljen: stranica izleta u temi, ali iza prijave u upravljanje (neovisno o kolačićima javnog dijela). */
function hk_pregled_izleta( int $id ): void {
	$p = get_post( $id );
	if ( ! $p || 'izlet' !== $p->post_type || ! ( current_user_can( 'edit_post', $id ) || hk_moj_vodic() ) ) {
		status_header( 404 );
		hk_html( 'Nije pronađeno', '<h1>Izlet ne postoji</h1><p><a href="' . esc_url( home_url( '/upravljanje/izleti/' ) ) . '">Natrag na izlete</a></p>', true );
		return;
	}
	global $wp_query, $wp_the_query;
	$wp_query = $wp_the_query = new WP_Query( array( 'p' => $id, 'post_type' => 'izlet', 'post_status' => 'any' ) );
	if ( ! $wp_query->posts ) { // vodič nema pravo uređivanja tuđe skice, pa je upit isključio: postavi ručno, inače predložak padne na zadani
		$wp_query->posts = array( $p );
		$wp_query->post = $p;
		$wp_query->post_count = $wp_query->found_posts = $wp_query->max_num_pages = 1;
		$wp_query->queried_object = $p;
		$wp_query->queried_object_id = $id;
		$wp_query->is_404 = false;
		$wp_query->is_single = $wp_query->is_singular = true;
	}
	$GLOBALS['post'] = $p; // shortcodei u predlošku čitaju get_the_ID() iz globalnog $post
	setup_postdata( $p );
	remove_all_actions( 'template_redirect' ); // bez preusmjeravanja na adresu skice
	status_header( 200 );
	require ABSPATH . WPINC . '/template-loader.php';
}
