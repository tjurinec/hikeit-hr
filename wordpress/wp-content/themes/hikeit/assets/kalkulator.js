/* Kalkulator zarade izleta: čista funkcija izracunaj() + sučelje. Testovi: tests/kalkulator.test.js */
(function (root) {
	'use strict';

	/** "1.234,5" / "12,5" / "12.5" → broj; prazno → zadano; neispravno ili negativno → NaN. */
	function parsiraj(s, zadano) {
		s = String(s == null ? '' : s).trim().replace(/\s/g, '');
		if (s === '') return zadano;
		if (s.indexOf(',') >= 0) s = s.replace(/\./g, '').replace(',', '.');
		return /^\d*\.?\d+$|^\d+\.$/.test(s) ? parseFloat(s) : NaN;
	}

	/**
	 * u: { gosti, vodici, dani, cijena, smjestaj, noci, dodatno, gorivo:{dizel,benzin},
	 *      vozila:[{vrsta, broj, sjedala, najam, cestarine, km, potrosnja, gorivo}] }
	 * k: { minGostiju, preporukaVodica }
	 */
	function izracunaj(u, k) {
		k = k || { minGostiju: 5, preporukaVodica: 2 };
		var up = [], najam = 0, gorivo = 0, cestarine = 0, sjedala = 0, imaKombi = false, nedostajeGorivo = false;
		(u.vozila || []).forEach(function (v) {
			var n = v.broj || 0;
			if (n <= 0) return;
			var cg = (u.gorivo || {})[v.gorivo];
			if (!(cg > 0) && v.km > 0 && v.potrosnja > 0) nedostajeGorivo = true;
			najam += v.najam * u.dani * n;
			gorivo += v.km * v.potrosnja / 100 * (cg > 0 ? cg : 0) * n;
			cestarine += v.cestarine * n;
			sjedala += v.sjedala * n;
			if (v.vrsta === 'kombi') imaKombi = true;
		});
		var osnovna = najam + gorivo + cestarine;
		var smjestajPoGlavi = u.smjestaj * u.noci;
		var smjestaj = smjestajPoGlavi * (u.gosti + u.vodici);
		var troskovi = osnovna + smjestaj + u.dodatno;
		var prihod = u.cijena * u.gosti;
		var zarada = prihod - troskovi;
		var maxGostiju = Math.max(0, sjedala - u.vodici);
		// trošak(g) = osnovna + dodatno + smjestajPoGlavi*(g+vodici), prihod(g) = cijena*g → g = fiksno / (cijena − smještaj po gostu)
		var margina = u.cijena - smjestajPoGlavi, minGostiju = null;
		if (margina > 0) minGostiju = Math.max(0, Math.ceil(((osnovna + u.dodatno + smjestajPoGlavi * u.vodici) / margina) - 1e-9));
		if (sjedala === 0) up.push('Nije odabrano nijedno vozilo.');
		if (sjedala > 0 && u.vodici > sjedala) up.push('Više vodiča (' + u.vodici + ') nego sjedala u vozilima (' + sjedala + ').');
		if (sjedala > 0 && u.gosti > maxGostiju) up.push('Više gostiju (' + u.gosti + ') nego što stane u vozila (najviše ' + maxGostiju + ').');
		if (imaKombi && u.gosti < k.minGostiju) up.push('Ispod minimuma za održavanje izleta (' + u.gosti + ' od najmanje ' + k.minGostiju + ' gostiju za kombi).');
		if (u.vodici === 1) up.push('Preporuka su ' + k.preporukaVodica + ' vodiča po izletu.');
		if (nedostajeGorivo) up.push('Nedostaje cijena goriva.');
		return {
			prihod: prihod, najam: najam, gorivo: gorivo, cestarine: cestarine, osnovna: osnovna,
			smjestaj: smjestaj, dodatno: u.dodatno, troskovi: troskovi, zarada: zarada,
			troskoviPoGostu: u.gosti > 0 ? troskovi / u.gosti : null,
			minGostiju: minGostiju,
			zaradaPoVodicu: u.vodici > 0 ? zarada / u.vodici : null,
			sjedala: sjedala, maxGostiju: maxGostiju, slobodno: Math.max(0, maxGostiju - u.gosti),
			upozorenja: up
		};
	}

	if (typeof module !== 'undefined') module.exports = { izracunaj: izracunaj, parsiraj: parsiraj };
	if (typeof document === 'undefined' || !root.HK_KALK) return;

	/* ------------------------------------------------------------ sučelje */
	var K = root.HK_KALK, $ = function (s, r) { return (r || document).querySelector(s); };
	var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
	var forma = $('#kalk'), noci_diran = false;
	var eur = function (x) { return x == null ? '—' : x.toLocaleString('hr-HR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €'; };

	function polje(el, zadano, min) { // vraća broj ili NaN; neispravan unos označi
		var v = parsiraj(el.value, zadano);
		var ok = v === undefined || (v === v && v >= (min || 0));
		el.classList.toggle('neispravno', !ok);
		return ok ? v : NaN;
	}

	function procitaj() {
		var greske = false;
		var g = function (el, zadano, min) { var v = polje(typeof el === 'string' ? $('#' + el) : el, zadano, min); if (v !== v) greske = true; return v; };
		var u = {
			gosti: g('k-gosti'), vodici: g('k-vodici', K.vodiciZadano, 1), dani: g('k-dani', undefined, 1), cijena: g('k-cijena'),
			smjestaj: g('k-smjestaj', 0), noci: g('k-noci'), dodatno: g('k-dodatno', 0),
			gorivo: { dizel: g('k-g-dizel', 0), benzin: g('k-g-benzin', 0) }, vozila: []
		};
		if (u.gosti === undefined) u.gosti = 0;
		if (u.cijena === undefined) u.cijena = 0;
		if (u.dani === undefined) u.dani = 1;
		if (u.noci === undefined || !noci_diran) u.noci = Math.max(0, (u.dani || 1) - 1);
		if (!noci_diran) $('#k-noci').value = u.noci;
		$$('.vozilo', forma).forEach(function (blok) {
			var vrsta = blok.dataset.vrsta, uklj = $('.uklj', blok).checked, c = K.vozila[vrsta];
			$('.polja', blok).hidden = !uklj;
			if (!uklj) return;
			var f = function (n, zadano, min) { return g($('[name=' + n + ']', blok), zadano, min); };
			u.vozila.push({
				vrsta: vrsta, broj: f('broj', 1, 1), sjedala: f('sjedala', c.sjedala, 1), najam: f('najam', 0), cestarine: f('cestarine', 0),
				km: f('km', 0), potrosnja: f('potrosnja', c.potrosnja), gorivo: $('[name=gorivo]', blok).value
			});
		});
		return { u: u, greske: greske };
	}

	function prikazi() {
		var p = procitaj(), izl = $('#izlaz');
		if (p.greske) { izl.innerHTML = '<p class="gr">Neispravan unos: koristite nenegativne brojeve (decimalni zarez je u redu).</p>'; return; }
		var r = izracunaj(p.u, K), red = function (n, v) { return '<tr><td>' + n + '</td><td class="br">' + v + '</td></tr>'; };
		var h = '<div class="zarada' + (r.zarada < 0 ? ' minus' : '') + '"><span>Ukupna zarada</span><b>' + eur(r.zarada) + '</b></div>';
		h += r.upozorenja.map(function (w) { return '<p class="gr">' + w + '</p>'; }).join('');
		h += '<table>' + red('Prihod (' + p.u.gosti + ' × ' + eur(p.u.cijena) + ')', eur(r.prihod))
			+ red('Najam vozila', eur(r.najam)) + red('Gorivo', eur(r.gorivo)) + red('Cestarine', eur(r.cestarine))
			+ red('<b>Osnovna cijena</b>', '<b>' + eur(r.osnovna) + '</b>')
			+ red('Smještaj (gosti i vodiči)', eur(r.smjestaj)) + red('Dodatni troškovi', eur(r.dodatno))
			+ red('<b>Ukupni troškovi</b>', '<b>' + eur(r.troskovi) + '</b>') + '</table>';
		h += '<table>' + red('Ukupni troškovi po gostu', eur(r.troskoviPoGostu))
			+ red('Najmanje gostiju za pokriće troškova', r.minGostiju == null ? 'nikad (smještaj ≥ cijena)' : r.minGostiju)
			+ red('Zarada po vodiču', eur(r.zaradaPoVodicu))
			+ red('Sjedala u vozilima', r.sjedala) + red('Najviše gostiju (sjedala − vodiči)', r.maxGostiju) + red('Slobodnih mjesta', r.slobodno) + '</table>';
		izl.innerHTML = h;
	}

	forma.addEventListener('input', function (e) { if (e.target.id === 'k-noci') noci_diran = e.target.value.trim() !== ''; prikazi(); });
	forma.addEventListener('change', prikazi);
	forma.addEventListener('click', function (e) {
		var b = e.target.closest('[data-korak]');
		if (!b) return;
		var i = b.parentNode.querySelector('input'), v = parsiraj(i.value, 0);
		i.value = Math.max(+i.dataset.min || 0, (v !== v ? 0 : v) + (+b.dataset.korak));
		i.dispatchEvent(new Event('input', { bubbles: true }));
	});
	forma.addEventListener('submit', function (e) { e.preventDefault(); });
	prikazi();
})(typeof window !== 'undefined' ? window : globalThis);
