#!/usr/bin/env python3
"""Reproduce the verified 5.87.5 localization delta using Babel 2.18.0."""
from pathlib import Path
from babel.messages.pofile import read_po, write_po
from babel.messages.mofile import write_mo
import re, json, hashlib, gettext, io
root=Path(__file__).resolve().parents[2]
lang=root/'languages'
delta=json.loads((root/'tools/release/yseo_5875_locale_delta.json').read_text())
first=delta['replacement_first_sentence']
extra=delta['correct_existing_translations']
old=delta['old_msgid']
new=delta['new_msgid']
ads=delta['reconcile_pot_msgids']
def catalog(p): return read_po(io.BytesIO(p.read_bytes()),abort_invalid=True)
def entries(c): return {(m.id,m.context):m for m in c if m.id}
def write(p,c):
    with p.open('wb') as f: write_po(f,c,width=79)
pot=lang/'yablonsky-seo.pot'
c=catalog(pot)
c.delete(old)
c.add(new,locations=[('src/Admin/SeoEditorController.php',616)])
for k in ads: c.add(k,locations=[('src/Admin/SeoEditorController.php',1)])
source=(root/'src/Admin/SeoEditorController.php').read_text().splitlines()
for k in [new]+ads:
    loc=[('src/Admin/SeoEditorController.php',i+1) for i,l in enumerate(source) if k in l]
    assert loc,k
    c.get(k).locations=loc
c.version='5.87.5'
write(pot,c)
keys=set(entries(c))
assert len(keys)==2387
assert len(list(lang.glob('*.po')))==35
for po in sorted(lang.glob('*.po')):
    locale=po.stem.split('seo-')[-1]
    c=catalog(po)
    before=entries(c)
    oldm=c.get(old)
    assert oldm and isinstance(oldm.string,str)
    s=oldm.string
    hit=re.search(r'[.。।؟۔](?:\s|(?=\S))',s)
    assert hit,(locale,s)
    tail=s[hit.end()-(1 if hit.group()[-1].isspace() else 0):]
    if locale in delta['replace_complete_suffix']: tail=delta['replace_complete_suffix'][locale]
    if locale not in ('ja','zh_CN','zh_TW') and tail and not tail[0].isspace(): tail=' '+tail
    c.delete(old)
    c.add(new,first[locale]+tail,locations=[('src/Admin/SeoEditorController.php',616)])
    if locale in extra:
        for k,v in zip(ads,extra[locale]):
            c.get(k).string=v
            c.get(k).flags.discard('fuzzy')
    c.version='5.87.5'
    after=entries(c)
    assert set(after)==keys
    for k,m in after.items():
        assert m.string and 'fuzzy' not in m.flags,(locale,k,m.flags)
        if k not in [(new,None)]+[(a,None) for a in ads]:
            assert m.string==before[k].string,(locale,k)
    mo=po.with_suffix('.mo')
    oldg=gettext.GNUTranslations(io.BytesIO(mo.read_bytes()))
    write(po,c)
    with mo.open('wb') as f: write_mo(f,c)
    reread=catalog(po)
    assert {k:m.string for k,m in entries(reread).items()}=={k:m.string for k,m in after.items()}
    g=gettext.GNUTranslations(io.BytesIO(mo.read_bytes()))
    for k,v in oldg._catalog.items():
        if k not in ('',old,*ads): assert g._catalog.get(k)==v,(locale,k)
    assert g.gettext(new)==after[(new,None)].string
    print(locale,len(after),'PASS')
for fn in ['product-translation-progress.json','product-translation-status.json']:
    p=root/'data'/fn
    j=json.loads(p.read_text())
    j['version']='2026-12-01'
    j['catalog']='5.87.5-2387'
    j['source_catalog_sha256']=hashlib.sha256(pot.read_bytes()).hexdigest()
    j['policy']='5.87.5 catalog reconciliation: English source and 35 bundled PO/MO packs; technical key coverage only, not community approval or native-speaker review.'
    def update(o):
        if isinstance(o,dict):
            for k,v in o.items():
                if k in ('source_messages','translated_messages') and v==2385: o[k]=2387
                elif k=='translated_messages_by_locale': o[k]={a:2387 for a in v}
                else: update(v)
        elif isinstance(o,list):
            for v in o: update(v)
    update(j)
    p.write_text(json.dumps(j,ensure_ascii=False,indent=2)+'\n')
manifest_path=root/'SHA256SUMS.txt'
files=[line.split('  ',1)[1] for line in manifest_path.read_text().splitlines() if not line.startswith('#') and line.strip()]
assert len(files)==283 and len(set(files))==283
manifest='# YSEO 5.87.5 SHA256 manifest excluding itself\n# Reference YABLONSKY_PRODUCT_VERSIONING_CANON_v1.0.0_2026-09-21.md\n'+''.join(hashlib.sha256((root/k).read_bytes()).hexdigest()+'  '+k+'\n' for k in sorted(files))
assert hashlib.sha256(manifest.encode()).hexdigest()=='ba5872eb0d0ffdcbd76f4cd47f3d992b834a8abb4a127def0bd9672f7cd9bb0b', 'Package manifest differs from tested candidate; do not commit.'
manifest_path.write_text(manifest)
print('Exact candidate manifest verified.')
