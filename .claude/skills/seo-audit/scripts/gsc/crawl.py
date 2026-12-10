"""Crawl a URL list as Googlebot (3 parallel, partner boxes are small). Usage: crawl.py urls.txt out.crawl
Each line: <num_redirects> <http_code> <url> -> <final url>.  "1 200" fine, "0 404" dead, "1 404" 301->dead, "2 200" chain."""
import sys, subprocess, concurrent.futures as cf
src, dst = sys.argv[1], sys.argv[2]
urls = [u.strip() for u in open(src) if u.strip()]
UA='Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'
def go(u):
    r = subprocess.run(['curl','-s','-o','/dev/null','--max-redirs','10','--max-time','40','-A',UA,'-L','-w','%{num_redirects} %{http_code} %{url_effective}',u],capture_output=True,text=True)
    n,c,e = (r.stdout.split(' ',2)+['','',''])[:3]
    return f"{n} {c} {u} -> {e}"
with cf.ThreadPoolExecutor(3) as ex:
    res = list(ex.map(go, urls))
open(dst,'w').write('\n'.join(res)+'\n')
