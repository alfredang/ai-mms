"""List old nested category paths (root-alias/parent/child.html) that have no rewrite row, with the live page each should go to.
Usage: nested_paths.py tree.tsv out.tsv
tree.tsv (mysql --batch -N): C entity_id parent_id path level is_active url_key(store 0) url_key(site store)
                             R request_path target_path options          (core_url_rewrite rows of the site's store)
out.tsv: path <tab> target. Crawl both columns before inserting RP rows (partner DB only)."""
import re, sys
# level-2 category id -> root names used now and in the past (GH; edit per site)
ROOTS = {'3': ['adult-training-courses-ghana', 'adult-training-courses'], '6': ['software-training-courses'],
         '36': ['certification-courses-ghana', 'certification-exam-prep-courses'], '25': ['artificial-intelligence-courses'],
         '64': ['specialisation-courses']}
rows = [l.rstrip('\n').split('\t') for l in open(sys.argv[1])]
C = {r[1]: (r[3].split('/'), int(r[4]), r[7] if r[7] != 'NULL' else r[6]) for r in rows if r[0] == 'C'}
R = {r[1]: (r[2], r[3]) for r in rows if r[0] == 'R'}
bare = lambda k: re.sub(r'-retired.*$', '', k)
def final(p):
    for _ in range(6):
        if p not in R: return None
        if not R[p][1].startswith('R'): return p
        p = R[p][0]
out = {}
for path, level, key in C.values():
    if level < 3 or key == 'NULL' or path[2] not in ROOTS: continue
    leaf, mids = bare(key) + '.html', tuple(bare(C[x][2]) for x in path[3:-1])
    for root in ROOTS[path[2]]:
        for m in {mids, ()}:
            p = '/'.join([root, *m, leaf])
            if p not in R: out[p] = final(leaf)
open(sys.argv[2], 'w').write(''.join(f'{p}\t{t}\n' for p, t in sorted(out.items())))
print(len(out), 'missing,', sum(t is None for t in out.values()), 'without a target')
