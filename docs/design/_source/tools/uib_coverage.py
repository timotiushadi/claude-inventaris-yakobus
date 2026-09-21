import re, datetime
SRC='docs/design/UI_BLUEPRINT.md'   # diarahkan ke Blueprint v2.0 pada 21 September 2026 (sesi 8)
md=open(SRC,encoding='utf-8').read()
if md.lstrip().startswith('<!--'): md=md.split('-->',1)[1]   # salinan provenance v1.1 tetap terbaca
lines=md.split('\n')

def seg(start,end):
    i=next(k for k,l in enumerate(lines) if l.startswith(start))
    try: j=next(k for k,l in enumerate(lines) if k>i and l.startswith(end))
    except StopIteration: j=len(lines)
    return '\n'.join(lines[i:j])

s5   = seg('# 5.','# 6.')
s7   = seg('# 7.','# 8.')
s8   = seg('# 8.','# 9.')
s92  = seg('## 9.2','## 9.3')
s101 = seg('## 10.1','## 10.2')

# ---- daftar induk layar dari §5 ----
screens=[]; groups={}; cur=None
for l in s5.split('\n'):
    h=re.match(r'## Grup ([A-N])\s*[—-]\s*(.+)',l)
    if h:
        cur=h.group(1); groups[cur]=h.group(2).strip(); continue
    c=[x.strip() for x in l.strip().strip('|').split('|')] if l.startswith('|') else None
    if c and re.fullmatch(r'SCR-[A-N][0-9]{2}',c[0]):
        nama=re.sub(r'\s*_\(v2\.0[^)]*\)_','',c[1]).strip()
        screens.append((c[0],nama,cur))
ids=[s[0] for s in screens]
assert len(ids)==len(set(ids)), 'ID ganda di §5'

def members(letter):
    return [i for i in ids if i[4]==letter]

ID_ONLY=re.compile(r'^(?:[\s,;`\u00b7]|SCR-[A-N][0-9]{2}(?:\s*[\u2013\u2014-]\s*[A-N]?[0-9]{2})?|seluruh\s+SCR-[A-N])+$')

def id_cells(text):
    """Hanya sel tabel yang SELURUHNYA berisi daftar ID yang dianggap baris milik layar.

    Penyebutan ID di dalam kalimat — catatan AC-07 di §7, catatan RP di §8, kolom
    State Khusus di §9.2 — bukan baris milik layar tersebut, jadi tidak dihitung.
    Sebelum koreksi 15 September 2026 (sesi 3) seluruh teks bagian dipindai apa adanya,
    sehingga SCR-A06 terbaca eksplisit di §7 dan §9.2 padahal tidak punya baris sendiri.
    """
    out=[]
    for line in text.split('\n'):
        if not line.lstrip().startswith('|'): continue
        for cell in line.strip().strip('|').split('|'):
            c=cell.strip()
            if c and 'SCR-' in c and ID_ONLY.match(c): out.append(c)
    return out

def cover(text):
    """kembalikan dict id -> 'E' eksplisit | 'R' rentang | 'G' kolektif"""
    res={}
    work='\n'.join(id_cells(text))
    # kolektif: "seluruh SCR-X"
    for m in re.finditer(r'seluruh\s+SCR-([A-N])\b',work):
        for i in members(m.group(1)): res.setdefault(i,'G')
    work=re.sub(r'seluruh\s+SCR-[A-N]\b',' ',work)
    # rentang: SCR-A04–A07 / SCR-C04–C09
    for m in re.finditer(r'SCR-([A-N])([0-9]{2})\s*[–—-]\s*([A-N])?([0-9]{2})',work):
        g1,n1,g2,n2=m.group(1),int(m.group(2)),m.group(3) or m.group(1),int(m.group(4))
        if g1==g2:
            for n in range(n1,n2+1):
                cand='SCR-%s%02d'%(g1,n)
                if cand in ids: res[cand]='R'
    work=re.sub(r'SCR-([A-N])([0-9]{2})\s*[–—-]\s*([A-N])?([0-9]{2})',' ',work)
    # eksplisit
    for m in re.finditer(r'SCR-[A-N][0-9]{2}',work):
        res[m.group(0)]='E'
    return res

cols=[('§5 Screen Inventory',cover(s5)),
      ('§7 Akses Role',cover(s7)),
      ('§8 Responsif',cover(s8)),
      ('§9.2 State',cover(s92)),
      ('§10.1 Traceability',cover(s101))]

MARK={'E':'✓','R':'R','G':'G'}
today=datetime.date.today().isoformat()

o=[]
o.append('# UIB_COVERAGE — Matriks Silang Cakupan Layar UI Blueprint')
o.append('')
o.append('**Dibuat:** 10 September 2026 · **Dibangkitkan ulang:** %s (sesi 8, dari Blueprint v2.0) · **Status:** alat ukur, bukan hasil audit'%today)
o.append('')
o.append('**Pendeteksi baris dikoreksi 15 September 2026 (sesi 3).** Sebelumnya seluruh teks satu bagian')
o.append('dipindai apa adanya, sehingga sebuah layar tertandai `✓` walau namanya hanya muncul di dalam')
o.append('kalimat milik baris lain. Sekarang hanya sel yang **seluruhnya** berisi daftar ID yang dihitung.')
o.append('Akibatnya `SCR-A06` berubah dari `✓` menjadi `R` di §7 dan menjadi kosong di §9.2 — lihat U-21')
o.append('pada `docs/design/AUDIT_UIB.md`.')
o.append('')
o.append('Sumber tunggal matriks ini: `%s` — UI Blueprint v2.0.'%SRC)
o.append('Sebelum 21 September 2026 sumbernya salinan provenance v1.1 (`docs/design/_source/UI_BLUEPRINT_v1_1_extracted.md`),')
o.append('yang tetap ada sebagai asal yang beku.')
o.append('Matriks dibangkitkan secara mekanis dari berkas itu, bukan dibaca manual.')
o.append('')
o.append('---')
o.append('')
o.append('## Cara membaca')
o.append('')
o.append('Matriks ini **hanya mencatat keberadaan**, bukan kebenaran. Sel terisi berarti layar itu')
o.append('disebut di bagian tersebut — bukan berarti isinya benar, lengkap, atau konsisten.')
o.append('')
o.append('| Tanda | Arti |')
o.append('|---|---|')
o.append('| `✓` | Disebut eksplisit dengan ID sendiri |')
o.append('| `R` | Tercakup lewat rujukan rentang, mis. `SCR-A04–A07` — ID sendiri tidak muncul terpisah |')
o.append('| `G` | Tercakup lewat rujukan kolektif, mis. "seluruh SCR-L" — ID sendiri tidak muncul terpisah |')
o.append('| *(kosong)* | **Calon temuan.** Layar tidak ditemukan di bagian itu. Belum diverifikasi — bisa jadi memang lubang, bisa jadi disebut dengan cara lain yang tidak terbaca mesin |')
o.append('')
o.append('> **Sel kosong bukan temuan.** Sejak Blueprint v2.0 setiap layar wajib punya baris di §5,')
o.append('> §7 (kecuali Grup H, catatan AC-01), §8, §9.2, dan §10.1; sel kosong berarti kewajiban itu belum')
o.append('> terpenuhi dan perlu diperiksa, bukan langsung disebut lubang.')
o.append('')
o.append('Tanda `R` dan `G` juga bukan temuan. Keduanya sah menurut dokumen; dicatat terpisah')
o.append('semata agar sesi verifikasi tahu bahwa layar itu tidak punya baris sendiri.')
o.append('')
o.append('---')
o.append('')
o.append('## Matriks')
o.append('')
for letter in sorted(groups):
    o.append('### Grup %s — %s'%(letter,groups[letter]))
    o.append('')
    o.append('| ID | Nama Screen | §5 Inventory | §7 Akses Role | §8 Responsif | §9.2 State | §10.1 Traceability |')
    o.append('|---|---|:---:|:---:|:---:|:---:|:---:|')
    for sid,name,g in screens:
        if g!=letter: continue
        cells=[MARK.get(c[1].get(sid,''),'') for c in cols]
        o.append('| `%s` | %s | %s |'%(sid,name,' | '.join(cells)))
    o.append('')

# rekap
o.append('---')
o.append('')
o.append('## Rekapitulasi')
o.append('')
o.append('### Jumlah layar per bagian')
o.append('')
o.append('| Bagian | Eksplisit `✓` | Rentang `R` | Kolektif `G` | Terisi | Kosong (calon temuan) |')
o.append('|---|---:|---:|---:|---:|---:|')
for nm,c in cols:
    e=sum(1 for i in ids if c.get(i)=='E'); r=sum(1 for i in ids if c.get(i)=='R'); g=sum(1 for i in ids if c.get(i)=='G')
    o.append('| %s | %d | %d | %d | %d | %d |'%(nm,e,r,g,e+r+g,len(ids)-(e+r+g)))
o.append('')
o.append('Total layar di §5: **%d**.'%len(ids))
o.append('')
o.append('### Daftar sel kosong per bagian')
o.append('')
o.append('Daftar mentah untuk dipakai sesi verifikasi. Urutan mengikuti §5.')
o.append('')
for nm,c in cols:
    miss=[i for i in ids if i not in c]
    o.append('**%s** — %d calon temuan'%(nm,len(miss)))
    o.append('')
    o.append('%s'%(', '.join('`%s`'%m for m in miss) if miss else '_(tidak ada)_'))
    o.append('')
o.append('### Layar dengan lebih dari satu sel kosong')
o.append('')
o.append('| ID | Nama Screen | Bagian yang kosong | Jumlah |')
o.append('|---|---|---|---:|')
rows=[]
for sid,name,g in screens:
    miss=[nm for nm,c in cols if sid not in c]
    if len(miss)>=2: rows.append((len(miss),sid,name,miss))
rows.sort(key=lambda x:(-x[0],x[1]))
if rows:
    for n,sid,name,miss in rows:
        o.append('| `%s` | %s | %s | %d |'%(sid,name,', '.join(m.split()[0] for m in miss),n))
else:
    o.append('| — | — | — | — |')
o.append('')
o.append('---')
o.append('')
o.append('## Batasan alat ini')
o.append('')
o.append('Yang **tidak** diperiksa matriks ini, dan karena itu tidak boleh disimpulkan darinya:')
o.append('')
o.append('- Apakah isi baris di tiap bagian benar dan sejalan dengan MRD v9.5 / PRD / ADR.')
o.append('- Apakah nama layar konsisten antar bagian (§5 menulis "Ubah Status Aset", §7 menulis "Ubah Status (di luar audit)" — perbedaan semacam ini tidak terdeteksi di sini).')
o.append('- Apakah ada layar yang disebut di §7/§8/§9.2/§10.1 tetapi **tidak ada** di §5.')
o.append('- Apakah rujukan `R` dan `G` menutup layar yang benar-benar dimaksud penulis.')
o.append('- Apakah §6 User Flow, §9.3, §10.2, dan §10.3 memuat layar yang tidak terdaftar.')
o.append('- Penyebutan ID di dalam kalimat (catatan AC di §7, catatan RP di §8, kolom State Khusus di §9.2) — sengaja tidak dihitung sebagai baris milik layar itu.')
o.append('')
o.append('Cara membangkitkan ulang, dari akar repo:')
o.append('')
o.append('```')
o.append('python3 docs/design/_source/tools/uib_coverage.py')
o.append('```')
o.append('')
o.append('Matriks harus dibangkitkan ulang, bukan disunting tangan, bila salinan provenance berubah.')
o.append('')
open('docs/design/UIB_COVERAGE.md','w',encoding='utf-8',newline='\n').write('\n'.join(o)+'\n')
print('OK, layar:',len(ids),'grup:',len(groups))
for nm,c in cols:
    print('  ',nm,'terisi',len([i for i in ids if i in c]),'kosong',len([i for i in ids if i not in c]))
