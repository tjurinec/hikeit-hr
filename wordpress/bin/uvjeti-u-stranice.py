#!/usr/bin/env python3
"""ponuda/uvjeti-putovanja.txt → bin/uvjeti-stranice.json (slug → naslov + HTML, HR pa EN). Učitavanje: wp eval-file bin/uvjeti-uvoz.php"""
import html, json, os, re
os.chdir(os.path.dirname(os.path.abspath(__file__)))
SLUG = {'1': ('osnovne-informacije', 'Osnovne informacije', 'Basic information'),
        '2': ('opci-uvjeti-putovanja', 'Opći uvjeti putovanja', 'General terms of travel'),
        '3': ('predugovorne-informacije', 'Predugovorne informacije', 'Pre-contractual information'),
        '4': ('putno-osiguranje', 'Putno osiguranje', 'Travel insurance'),
        '5': ('izjava-sudionika', 'Izjava sudionika', 'Participant statement')}
t = open('../../ponuda/uvjeti-putovanja.txt', encoding='utf-8').read()
t = re.sub(r'\s*\[(PROVJERITI|CHECK)[^\]]*\]', '', t)  # interne napomene ne idu na stranicu
N = {'1': ('Osnovne informacije', 'Basic information'), '2': ('Opći uvjeti putovanja', 'General terms of travel'), '4': ('Putno osiguranje', 'Travel insurance'), '5': ('Izjava sudionika', 'Participant statement')}
t = re.sub(r'stranic[aiue] ([1245])\b', lambda m: 'stranici „%s”' % N[m.group(1)][0], t)
t = re.sub(r'page ([1245])\b', lambda m: 'the “%s” page' % N[m.group(1)][1], t)
for a, b in (('[datum objave]', '14. 12. 2026.'), ('[date]', '14 Dec 2026'), ('[po dogovoru / pon–pet …]', 'po dogovoru')):
    t = t.replace(a, b)

def pretvori(blok):
    redovi = []  # (vrsta, tekst)
    for r in blok.split('\n'):
        if not r.strip(): continue
        if redovi and r.lstrip()[:1].islower() and redovi[-1][0] in ('p', 'li'): redovi[-1][1] += ' ' + r.strip(); continue  # prelomljen redak
        m = re.match(r'^\s{5,}- (.*)', r)
        if m: redovi.append(['li', m.group(1)]); continue
        if r.startswith(' - ') or r.startswith('- '): redovi.append(['li', r.split('- ', 1)[1]]); continue
        if re.match(r'^\s{3}\S', r) and redovi and not re.match(r'^\s{3}(Izlet s|Jednodnevni|Trips with|One-day|Instead|Ako putnik|No refund)', r) and redovi[-1][0] != 'li':
            redovi[-1][1] += ' ' + r.strip(); continue
        if re.match(r'^\s{3}(Izlet s|Jednodnevni|Trips with|One-day)', r): redovi.append(['h', r.strip()]); continue
        if re.match(r'^\s{3}\S', r): redovi.append(['p', r.strip()]); continue
        if r.startswith(' ') and redovi and redovi[-1][0] == 'li': redovi[-1][1] += ' ' + r.strip(); continue
        redovi.append(['p', r.strip()])
    o, u = '', False
    for v, x in redovi:
        if v != 'li' and u: o += '</ul>'; u = False
        if v == 'li' and not u: o += '<ul>'; u = True
        x = html.escape(x)
        x = re.sub(r'^(\d+\.\s[^.]+\.)', r'<strong>\1</strong>', x)
        x = re.sub(r'^([A-ZČĆŽŠĐ][^:.]{2,40}:)(\s|$)', r'<strong>\1</strong> ', x) if v == 'p' and not x.startswith('<strong>') else x
        o += {'li': '<li>%s</li>', 'p': '<p>%s</p>', 'h': '<p><strong>%s</strong></p>'}[v] % x
    return o + ('</ul>' if u else '')

izlaz = {}
dijelovi = re.split(r'#{10,}\n', t)[1:]
for naslov, dio in zip(dijelovi[::2], dijelovi[1::2]):
    n = naslov[0]
    if n not in SLUG: continue
    hr, en = re.split(r'--- EN ---\n', dio.split('--- HR ---\n', 1)[1])
    slug, nh, ne = SLUG[n]
    en = en.split('\n############')[0]
    hr = re.sub(r'\n\(.*?\)\n$', '\n', hr)
    if n == '5': hr, en = (re.sub(r'\[[^\]]+\]', '________', x) for x in (hr, en))
    izlaz[slug] = {'title': nh, 'content': '<!-- wp:html -->\n<p><a href="#en">English version ↓</a></p><section lang="hr">' + pretvori(hr)
        + '</section><section lang="en" id="en"><h2>' + html.escape(ne) + '</h2>' + pretvori(en) + '</section>\n<!-- /wp:html -->'}
L = lambda j, a, b: '<p><a href="/wp-content/themes/hikeit/assets/dokumenti/izjava-sudionika-%s.pdf">%s</a> · <a href="/wp-content/themes/hikeit/assets/dokumenti/izjava-sudionika-%s.docx">%s</a></p>' % (j, a, j, b)
c = izlaz['izjava-sudionika']['content']
c = c.replace('<section lang="hr">', '<section lang="hr">' + L('hr', 'Preuzmi PDF', 'Preuzmi Word')).replace('</h2>', '</h2>' + L('en', 'Download PDF', 'Download Word'), 1)
izlaz['izjava-sudionika']['content'] = c
json.dump(izlaz, open('uvjeti-stranice.json', 'w'), ensure_ascii=False)
print({k: len(v['content']) for k, v in izlaz.items()})
