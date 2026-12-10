"""final.tsv (path, target, how) + classify.tsv -> MY apply SQL. Usage: gensql.py <dir> <store_id> <base_url> <tag>"""
import csv, sys, re
S, STORE, BASE, TAG = sys.argv[1], sys.argv[2], sys.argv[3].rstrip('/'), sys.argv[4]
rows=[r for r in csv.reader(open(f'{S}/final.tsv'),delimiter='\t') if len(r)>1 and r[1]]
assert not [r for r in rows if r[0]!=r[0].lower() or len(r[0])>255 or "'" in r[0]+r[1] or '\\' in r[0]+r[1]]
cls={r[0]:r for r in csv.reader(open(f'{S}/classify.tsv'),delimiter='\t') if len(r)==4 and r[0]!='p'}
pids=set(); cids=set()
for p,*_ in rows:
    c=cls.get(p)
    if not c or '/' in p: continue
    pids |= {pid for pid,st in re.findall(r'P(\d+):[^:]*:st(\d)', c[2]) if st!='1'}
    cids |= {cid for cid,a in re.findall(r'C(\d+):act(\d)', c[3]) if a=='0'}
P=",".join(sorted(pids)) or "0"; C=",".join(sorted(cids)) or "0"
q=lambda s:"'"+s+"'"
A=lambda t,c:f"(SELECT attribute_id FROM eav_attribute WHERE entity_type_id={t} AND attribute_code='{c}')"
out=["SET NAMES utf8;","DROP TABLE IF EXISTS tmp_gsc_map; CREATE TABLE tmp_gsc_map (p VARCHAR(255) PRIMARY KEY, t VARCHAR(255) NOT NULL) DEFAULT CHARSET=utf8;"]
for i in range(0,len(rows),100):
    out.append("INSERT INTO tmp_gsc_map VALUES "+",".join(f"({q(r[0])},{q(r[1])})" for r in rows[i:i+100])+";")
out.append(f"""
CREATE TABLE IF NOT EXISTS bak_{TAG}_rewrite LIKE core_url_rewrite;
INSERT IGNORE INTO bak_{TAG}_rewrite SELECT r.* FROM core_url_rewrite r WHERE r.request_path IN (SELECT p FROM tmp_gsc_map) OR r.target_path IN (SELECT p FROM tmp_gsc_map);
CREATE TABLE IF NOT EXISTS bak_{TAG}_urlkey_p LIKE catalog_product_entity_varchar;
INSERT IGNORE INTO bak_{TAG}_urlkey_p SELECT * FROM catalog_product_entity_varchar WHERE entity_id IN ({P}) AND attribute_id IN ({A(4,'url_key')},{A(4,'url_path')});
CREATE TABLE IF NOT EXISTS bak_{TAG}_urlkey_c LIKE catalog_category_entity_varchar;
INSERT IGNORE INTO bak_{TAG}_urlkey_c SELECT * FROM catalog_category_entity_varchar WHERE entity_id IN ({C}) AND attribute_id IN ({A(3,'url_key')},{A(3,'url_path')});
CREATE TABLE IF NOT EXISTS bak_{TAG}_search AS SELECT query_id, redirect FROM catalogsearch_query WHERE 1=0;
INSERT INTO bak_{TAG}_search SELECT q.query_id, q.redirect FROM catalogsearch_query q JOIN tmp_gsc_map m ON q.redirect LIKE CONCAT('%/',m.p);
UPDATE catalog_product_entity_varchar v SET v.value=CONCAT(v.value,'-retired') WHERE v.entity_id IN ({P}) AND v.attribute_id={A(4,'url_key')} AND v.value NOT LIKE '%-retired'
 AND NOT EXISTS (SELECT 1 FROM catalog_product_entity_int s WHERE s.entity_id=v.entity_id AND s.value=1 AND s.attribute_id={A(4,'status')});
UPDATE catalog_product_entity_varchar v SET v.value=REPLACE(v.value,'.html','-retired.html') WHERE v.entity_id IN ({P}) AND v.attribute_id={A(4,'url_path')} AND v.value NOT LIKE '%-retired.html'
 AND NOT EXISTS (SELECT 1 FROM catalog_product_entity_int s WHERE s.entity_id=v.entity_id AND s.value=1 AND s.attribute_id={A(4,'status')});
UPDATE catalog_category_entity_varchar v SET v.value=CONCAT(v.value,'-retired') WHERE v.entity_id IN ({C}) AND v.attribute_id={A(3,'url_key')} AND v.value NOT LIKE '%-retired'
 AND NOT EXISTS (SELECT 1 FROM catalog_category_entity_int a WHERE a.entity_id=v.entity_id AND a.value=1 AND a.attribute_id={A(3,'is_active')});
UPDATE catalog_category_entity_varchar v SET v.value=REPLACE(v.value,'.html','-retired.html') WHERE v.entity_id IN ({C}) AND v.attribute_id={A(3,'url_path')} AND v.value NOT LIKE '%-retired.html'
 AND NOT EXISTS (SELECT 1 FROM catalog_category_entity_int a WHERE a.entity_id=v.entity_id AND a.value=1 AND a.attribute_id={A(3,'is_active')});
DELETE r FROM core_url_rewrite r JOIN tmp_gsc_map m ON r.request_path=m.p WHERE r.store_id={STORE};
INSERT INTO core_url_rewrite (store_id,id_path,request_path,target_path,is_system,options,description)
 SELECT {STORE}, CONCAT('gsc404-',MD5(m.p)), m.p, m.t, 0, 'RP', 'GSC 404 {TAG}' FROM tmp_gsc_map m ON DUPLICATE KEY UPDATE target_path=VALUES(target_path), options='RP';
UPDATE core_url_rewrite r JOIN tmp_gsc_map m ON r.target_path=m.p SET r.target_path=m.t WHERE r.store_id={STORE} AND r.options='RP' AND r.request_path<>m.t;
UPDATE catalogsearch_query q JOIN tmp_gsc_map m ON q.redirect LIKE CONCAT('%/',m.p) SET q.redirect=CONCAT('{BASE}/',m.t);
SELECT 'rp_rows', COUNT(*) FROM core_url_rewrite r JOIN tmp_gsc_map m ON r.request_path=m.p AND r.store_id={STORE} AND r.options='RP';
SELECT 'retired_p', COUNT(*) FROM catalog_product_entity_varchar WHERE entity_id IN ({P}) AND attribute_id={A(4,'url_key')} AND value LIKE '%-retired';
SELECT 'retired_c', COUNT(*) FROM catalog_category_entity_varchar WHERE entity_id IN ({C}) AND attribute_id={A(3,'url_key')} AND value LIKE '%-retired';
DROP TABLE tmp_gsc_map;""")
print("\n".join(out))
