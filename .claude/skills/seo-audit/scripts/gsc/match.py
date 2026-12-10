"""Map 404 paths to a live page. Usage: match.py <dir>  (reads classify.tsv, live.tsv, dis.tsv, sgmap.tsv; writes map.tsv)
Order: reviewed SG 301 target that is live here > same-name successor course > the course's deepest live category >
inactive category's name match / live parent > token match on category then course. Kids/tuition/tours -> LEAVE (404).
ALWAYS review every non-sg-map row by eye: token matches produce wrong pairs (digital-ic-design -> digital-media)."""
import csv, re, sys, collections
S = sys.argv[1]
STOP = set('malaysia malaysian singapore ghana courses course training trainings in and for the with of to a an html coures workshop workshops specialist professional essential essentials fundamentals masterclass introduction intro basic basics advanced level 1 2 3 4 5 days day series certification certified exam prep preparation'.split())
KIDS = re.compile(r'kids|children|child|parents|tuition|(?<![a-z])tours?(?![a-z])|primary|secondary|o-level|a-level|speed-typing|holiday|(?<![a-z])camps?(?![a-z])|chemistry|physics|math|science-for|floral|baking|cooking|psle|ib-', re.I)
def toks(s):
    s = s.lower().replace('.html','')
    t = re.findall(r'[a-z0-9]+', s)
    t = [re.sub(r'(?<=[a-z]{3})s$','',x) for x in t]
    return [x for x in t if x not in STOP and not re.fullmatch(r'\d{2,}', x)]
live_cat, live_prd = {}, {}
for r in csv.reader(open(f'{S}/live.tsv'), delimiter='\t'):
    if r[0]=='CAT' and int(r[5])>0 and '/' not in r[2]: live_cat[r[2]] = (r[3], int(r[4]), int(r[1]))
    if r[0]=='PRD': live_prd[r[2]] = (r[3], r[4], int(r[1]))
catid2path = {v[2]:k for k,v in live_cat.items()}
dp, dc = {}, {}
for r in csv.reader(open(f'{S}/dis.tsv'), delimiter='\t'):
    if r[0]=='DP': dp[int(r[1])] = (r[2], r[3], [int(x) for x in r[4].split(',') if x])
    if r[0]=='DC': dc[int(r[1])] = (int(r[2]), r[3])
sg = collections.defaultdict(list)
for r in csv.reader(open(f'{S}/sgmap.tsv'), delimiter='\t'):
    if len(r)>1: sg[r[0]].append(r[1].lstrip('/'))
cls = [r for r in csv.reader(open(f"{S}/classify.tsv"), delimiter="\t") if len(r)==4 and r[0]!="p"]
def best(tk, pool, namefn):
    tk = set(tk)
    if not tk: return None, 0
    sc = []
    for path, v in pool.items():
        pt = set(toks(path)) | set(toks(namefn(v)))
        ov = len(tk & pt)
        if ov: sc.append((ov/len(tk), ov, -len(pt), path))
    sc.sort(reverse=True)
    return (sc[0][3], round(sc[0][0],2)) if sc else (None, 0)
out = []
for p, rw, prod, cat in cls:
    leaf = p.split('/')[-1]
    how, tgt, conf = '', None, 0
    # existing working RP on store 2? -> crawl said 404 so treat as broken target
    if KIDS.search(p): how = 'LEAVE-kids/junk'
    elif '.' in leaf[:-5] and not leaf.endswith('.html'): how='LEAVE-junk'
    else:
        for t in sg.get(p, []):
            if t in live_prd or t in live_cat: tgt, how, conf = t, 'sg-map', 1; break
        if not tgt and prod != 'NULL':
            pid = int(re.search(r'P(\d+)', prod).group(1)); sku, name, cats = dp.get(pid, ('', '', []))
            t, c = best(toks(name), live_prd, lambda v: v[0])
            if c >= 0.8: tgt, how, conf = t, f'successor({name})', c
            else:
                lc = sorted([(live_cat[catid2path[c]][1], catid2path[c]) for c in cats if c in catid2path], reverse=True)
                if lc: tgt, how, conf = lc[0][1], f'own-cat({name})', 0.9
        if not tgt and cat != 'NULL':
            cid = int(re.search(r'C(\d+)', cat).group(1)); par, name = dc.get(cid, (0, ''))
            t, c = best(toks(name) or toks(leaf), live_cat, lambda v: v[0])
            if c >= 0.67: tgt, how, conf = t, f'cat-name({name})', c
            elif par in catid2path: tgt, how, conf = catid2path[par], f'cat-parent({name})', 0.7
        if not tgt:
            tk = toks(leaf)
            t, c = best(tk, live_cat, lambda v: v[0])
            if c >= 0.67: tgt, how, conf = t, 'tok-cat', c
            else:
                t2, c2 = best(tk, live_prd, lambda v: v[0])
                if c2 >= 0.8: tgt, how, conf = t2, 'tok-prd', c2
        if not tgt: how = how or 'NOMATCH'
    out.append((p, tgt or '', how, conf))
w = csv.writer(open(f'{S}/map.tsv','w'), delimiter='\t')
for o in out: w.writerow(o)
print(collections.Counter(o[2].split('(')[0] for o in out))
