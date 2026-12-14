#!/usr/bin/env python3
"""Izjava sudionika → Word i PDF, HR i EN (wp-content/themes/hikeit/assets/dokumenti/). Treba bin/uvjeti-stranice.json (bin/uvjeti-u-stranice.py) i LibreOffice."""
import json, os, re, subprocess, tempfile
os.chdir(os.path.dirname(os.path.abspath(__file__)))
izl = '../wp-content/themes/hikeit/assets/dokumenti'; os.makedirs(izl, exist_ok=True)
c = json.load(open('uvjeti-stranice.json', encoding='utf-8'))['izjava-sudionika']['content']
sek = dict(re.findall(r'<section lang="(\w+)"[^>]*>(.*?)</section>', c, re.S))
sek['en'] = re.sub(r'^<h2>.*?</h2>', '', sek['en'])
POD = {'hr': ('Izjava sudionika', 'hikeIT, turistička agencija, obrt za usluge, vl. Tomislav Jurinec · Rakitska cesta 116, 10437 Bestovje (Rakitje) · OIB 34480527423 · info@hikeit.hr · 091 222 9980', 'izjava-sudionika-hr'),
       'en': ('Participant statement', 'hikeIT, travel agency, sole proprietorship, owner Tomislav Jurinec · Rakitska cesta 116, 10437 Bestovje (Rakitje), Croatia · Tax ID 34480527423 · info@hikeit.hr · +385 91 222 9980', 'izjava-sudionika-en')}
for jez, (naslov, podaci, ime) in POD.items():
    tijelo = re.sub(r'</?strong>', '', sek[jez]).replace('________', '__________________________')
    tijelo = re.sub(r'(?:\s*)(Za maloljetnika|For a minor)', r'</p><p>\1', tijelo).replace('Date and signature:', '<br><br>Date and signature:').replace('Datum i potpis:', '<br><br>Datum i potpis:')
    h = f'<!doctype html><html lang="{jez}"><head><meta charset="utf-8"><title>{naslov}</title></head><body style="font-family:Arial;font-size:11pt"><h1 style="font-size:18pt">{naslov}</h1><p style="font-size:9pt;color:#555">{podaci}</p>{tijelo}</body></html>'
    with tempfile.TemporaryDirectory() as d:
        open(f'{d}/{ime}.html', 'w', encoding='utf-8').write(h)
        subprocess.run(['soffice', '--headless', '--convert-to', 'docx:MS Word 2007 XML', '--outdir', izl, f'{d}/{ime}.html'], check=True, capture_output=True)
        subprocess.run(['soffice', '--headless', '--convert-to', 'pdf', '--outdir', izl, f'{izl}/{ime}.docx'], check=True, capture_output=True)
print(sorted(os.listdir(izl)))
