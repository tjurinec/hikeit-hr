// Pokretanje: node --test tests/
const { test } = require('node:test');
const assert = require('node:assert/strict');
const { izracunaj, parsiraj } = require('../assets/kalkulator.js');

const blizu = (a, b) => assert.ok(Math.abs(a - b) < 0.005, `${a} ≠ ${b}`);
const kombi = { vrsta: 'kombi', broj: 1, sjedala: 9, najam: 100, cestarine: 67, km: 380, potrosnja: 10, gorivo: 'dizel' };
const osnova = { gosti: 5, vodici: 2, dani: 1, cijena: 60, smjestaj: 0, noci: 0, dodatno: 0, gorivo: { dizel: 1.76, benzin: 1.55 }, vozila: [kombi] };

test('osnovni primjer', () => {
	const r = izracunaj(osnova);
	blizu(r.osnovna, 233.88); blizu(r.zarada, 66.12); blizu(r.zaradaPoVodicu, 33.06);
	assert.equal(r.maxGostiju, 7); assert.equal(r.slobodno, 2);
});

test('smještaj i dodatni troškovi', () => {
	const r = izracunaj({ ...osnova, smjestaj: 40, noci: 1, dodatno: 30 });
	blizu(r.smjestaj, 280); blizu(r.zarada, 66.12 - 310);
});

test('kapacitet: kombi i auto', () => {
	const m = (vrsta, sjedala, vodici) => izracunaj({ ...osnova, vodici, vozila: [{ ...kombi, vrsta, sjedala }] }).maxGostiju;
	assert.equal(m('kombi', 9, 2), 7); assert.equal(m('kombi', 9, 1), 8);
	assert.equal(m('auto', 4, 1), 3); assert.equal(m('auto', 4, 2), 2);
});

test('najmanji broj gostiju (točna formula, smještaj ovisi o gostima)', () => {
	const u = { ...osnova, smjestaj: 40, noci: 1, dodatno: 30 };
	assert.equal(izracunaj(u).minGostiju, 18); // (233.88+30+80) / (60-40) = 17.19
	const bez = (g) => { const x = izracunaj({ ...u, gosti: g }); return x.prihod - x.troskovi; };
	assert.ok(bez(18) >= 0 && bez(17) < 0);
	assert.equal(izracunaj({ ...u, smjestaj: 60 }).minGostiju, null);
});

test('upozorenja', () => {
	const w = (u) => izracunaj({ ...osnova, ...u }).upozorenja.join('|');
	assert.match(w({ gosti: 4 }), /minimuma/);
	assert.match(w({ vodici: 1 }), /vodiča po izletu/);
	assert.match(w({ gosti: 8 }), /Više gostiju/);
	assert.match(w({ vodici: 10 }), /Više vodiča/);
	assert.match(w({ vozila: [] }), /nijedno vozilo/);
	assert.match(w({ gorivo: {} }), /cijena goriva/);
});

test('parsiranje unosa', () => {
	assert.equal(parsiraj('1,76'), 1.76); assert.equal(parsiraj('1.234,5'), 1234.5); assert.equal(parsiraj('12.5'), 12.5);
	assert.equal(parsiraj('', 0), 0); assert.ok(Number.isNaN(parsiraj('-3'))); assert.ok(Number.isNaN(parsiraj('abc')));
});
