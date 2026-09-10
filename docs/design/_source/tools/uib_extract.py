import sys, zipfile, hashlib, re
from xml.etree import ElementTree as ET

W='{http://schemas.openxmlformats.org/wordprocessingml/2006/main}'
src=sys.argv[1]; dst=sys.argv[2]

raw=open(src,'rb').read()
sha=hashlib.sha256(raw).hexdigest()
z=zipfile.ZipFile(src)
root=ET.fromstring(z.read('word/document.xml'))
body=root.find(W+'body')

def runtext(el):
    parts=[]
    for n in el.iter():
        if n.tag==W+'t': parts.append(n.text or '')
        elif n.tag==W+'tab': parts.append(' ')
        elif n.tag==W+'br': parts.append(' ')
    return ''.join(parts)

def style(p):
    pPr=p.find(W+'pPr')
    if pPr is None: return ''
    s=pPr.find(W+'pStyle')
    return (s.get(W+'val') if s is not None else '') or ''

def cell(tc):
    bits=[runtext(p).strip() for p in tc.findall(W+'p')]
    bits=[b for b in bits if b!='']
    return ' '.join(bits).replace('|','\\|').strip()

out=[]
blank=0
for ch in body:
    if ch.tag==W+'p':
        txt=runtext(ch).strip()
        st=style(ch)
        if txt=='':
            blank+=1
            if blank<=1: out.append('')
            continue
        blank=0
        if st=='Heading1': out.append(''); out.append('# '+txt); out.append('')
        elif st=='Heading2': out.append(''); out.append('## '+txt); out.append('')
        else: out.append(txt)
    elif ch.tag==W+'tbl':
        blank=0
        rows=[]
        for tr in ch.findall(W+'tr'):
            rows.append([cell(tc) for tc in tr.findall(W+'tc')])
        if not rows: continue
        width=max(len(r) for r in rows)
        rows=[r+['']*(width-len(r)) for r in rows]
        out.append('')
        out.append('| '+' | '.join(rows[0])+' |')
        out.append('|'+'---|'*width)
        for r in rows[1:]:
            out.append('| '+' | '.join(r)+' |')
        out.append('')

while out and out[0]=='': out.pop(0)
while out and out[-1]=='': out.pop()

header=[
'<!--',
'  SALINAN PROVENANCE — JANGAN DISUNTING.',
'  Hasil ekstraksi mentah dari docs/requirement/UI_Blueprint_Inventaris_v9_5_UIB_v1_1.docx',
'  sha256 sumber : '+sha,
'  Isi di bawah baris penutup komentar ini adalah teks dokumen apa adanya:',
'  tanpa perbaikan ejaan, tanpa penataan ulang, tanpa penilaian, tanpa penambahan.',
'  Satu-satunya penyesuaian mekanis: tabel Word ditulis ulang sebagai tabel pipa',
'  Markdown (baris pertama menjadi header + baris pemisah), dan karakter "|" di',
'  dalam sel di-escape menjadi "\\|". Urutan, kata, dan angka tidak diubah.',
'  Dokumen .docx asli tetap berada di docs/requirement/ dan tidak dihapus.',
'-->',
'']

open(dst,'w',encoding='utf-8',newline='\n').write('\n'.join(header+out)+'\n')
print('tulis:', dst)
print('baris:', len(header+out)+1)
print('sha256 sumber:', sha)
