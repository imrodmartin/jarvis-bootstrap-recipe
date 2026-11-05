#!/usr/bin/env python3
"""Pull the Joomla mirror apart into import JSON + a flat asset folder."""
import re, json, glob, os, shutil, html, urllib.parse, urllib.request
from datetime import datetime
import docparse

ROOT = 'mirror/littlemiamistatepark.org'
OUT = '/Users/rodmartin/Drupal/lmsp/import'
ASSETS = OUT + '/assets'
SITE = 'https://littlemiamistatepark.org'
os.makedirs(ASSETS, exist_ok=True)

dates = json.load(open('feed-dates.json'))
IMG_EXT = ('.jpg', '.jpeg', '.png', '.gif', '.webp', '.svg')
DOC_EXT = docparse.DOC_EXT


def rel(f):
    p = '/' + os.path.relpath(f, ROOT).removesuffix('.html')
    return '/' if p == '/index' else p.removesuffix('/index')


def section_of(h):
    m = re.search(r'<section class="article-content[^"]*"[^>]*>(.*?)</section>', h, re.S)
    return m.group(1) if m else None


def clean(s):
    return re.sub(r'\s+', ' ', html.unescape(s).replace(' ', ' ')).strip()


def title_of(h):
    m = re.search(r'<h1 class="article-title"[^>]*>(.*?)</h1>', h, re.S)
    if not m:
        m = re.search(r'<h1[^>]*class="[^"]*page-header[^"]*"[^>]*>(.*?)</h1>', h, re.S)
    if m:
        return clean(re.sub(r'<[^>]+>', '', m.group(1)))
    m = re.search(r'<title>(.*?)</title>', h, re.S)
    return clean(html.unescape(m.group(1)).split(' - ')[0]) if m else ''


def iso(d):
    if not d:
        return None
    try:
        return datetime.strptime(d[:25].strip(), '%a, %d %b %Y %H:%M:%S').strftime('%Y-%m-%d')
    except Exception:
        return None


def legacy_id(path):
    # The id is in the LAST segment: a path like
    # /park-and-trail/trail-safety/2-uncategorised/204-x must read 204, not 2.
    m = re.search(r'/(\d+)-[^/]*$', path)
    return int(m.group(1)) if m else 0


def listing_order(page):
    """The order a section's listing page puts its articles in (newest first)."""
    try:
        h = open(os.path.join(ROOT, page), encoding='utf-8', errors='replace').read()
    except OSError:
        return {}
    body = re.search(r'<div id="midCol".*?(?=<footer|<div id="botMod)', h, re.S)
    if not body:
        return {}
    seen, order = set(), {}
    for href in re.findall(r'href="(/[^"#?]+)"', body.group(0)):
        if href in seen:
            continue
        seen.add(href)
        if re.search(r'/\d+-[^/]*$', href):
            order[href] = len(order)
    return order


# ---------------------------------------------------------------- assets
staged, failed = {}, set()


def localpath(src):
    p = urllib.parse.unquote(src.split('?')[0].split('#')[0])
    if p.startswith('//'):
        p = 'https:' + p
    if p.startswith('http'):
        if 'littlemiamistatepark.org' not in p:
            return None
        p = '/' + p.split('littlemiamistatepark.org/', 1)[1]
    return p if p.startswith('/') else None


def stage(src):
    """Copy (or fetch) a referenced file into assets/ under a flat name."""
    p = localpath(src)
    if not p or p == '/':
        return None
    name = p.lstrip('/').replace('/', '_')
    if name in staged:
        return staged[name]
    if name in failed:
        return None
    disk = os.path.join(ROOT, p.lstrip('/'))
    dest = os.path.join(ASSETS, name)
    if os.path.isfile(disk):
        shutil.copy2(disk, dest)
    else:
        try:  # not in the mirror (article pages were fetched flat) - fetch it
            req = urllib.request.Request(SITE + urllib.parse.quote(p),
                                         headers={'User-Agent': 'Mozilla/5.0'})
            with urllib.request.urlopen(req, timeout=40) as r, open(dest, 'wb') as fh:
                shutil.copyfileobj(r, fh)
        except Exception:
            failed.add(name)
            if os.path.exists(dest):
                os.remove(dest)
            return None
    staged[name] = name
    return name


def rewrite(body):
    """Stage every referenced file and mark it ASSET:<name> for the importer."""
    imgs, docs = [], []

    def img_sub(m):
        n = stage(m.group(2))
        if n:
            imgs.append(n)
        return m.group(1) + (f'ASSET:{n}' if n else m.group(2)) + m.group(3)

    body = re.sub(r'(<img[^>]*?\ssrc=")([^"]+)(")', img_sub, body)

    def href_sub(m):
        src = m.group(2).lower().split('?')[0]
        if src.endswith(DOC_EXT) or src.endswith(IMG_EXT):
            n = stage(m.group(2))
            if n:
                (docs if src.endswith(DOC_EXT) else imgs).append(n)
                return m.group(1) + f'ASSET:{n}' + m.group(3)
        return m.group(0)

    body = re.sub(r'(<a[^>]*?\shref=")([^"]+)(")', href_sub, body)
    return body.strip(), sorted(set(imgs)), sorted(set(docs))


# ---------------------------------------------------------------- pages
# Listing pages become Drupal views, so only their intro blurb is kept.
LISTING = {
    '/park-and-trail/trail-safety': 'safety',
    '/park-and-trail/history-park-trail': 'history',
    '/volunteers/archive2': 'archive',
    '/volunteers/documents-forms': 'documents',
    '/volunteers/meetings': 'meetings',
}

pages, news, safety, history, skipped = [], [], [], [], []
for f in sorted(glob.glob(ROOT + '/**/*.html', recursive=True)):
    path = rel(f)
    if re.search(r'\.(pdf|docx?|xlsx?)$', path, re.I):
        continue
    h = open(f, encoding='utf-8', errors='replace').read()
    body = section_of(h)
    if body is None:
        skipped.append(path)
        continue
    body, imgs, docs = rewrite(body)
    rec = {
        'path': path, 'title': title_of(h), 'body': body,
        'date': iso(dates.get(path, {}).get('date')),
        'legacy_id': legacy_id(path), 'images': imgs, 'documents': docs,
    }
    if path == '/':
        rec['kind'] = 'home'
        pages.append(rec)
    elif path in LISTING:
        rec['kind'] = 'listing:' + LISTING[path]
        pages.append(rec)
    elif path.startswith('/park-and-trail/trail-safety/'):
        safety.append(rec)
    elif path.startswith('/park-and-trail/history-park-trail/'):
        history.append(rec)
    elif re.match(r'^/(\d+-|2-uncategorised/)', path):
        news.append(rec)
    else:
        rec['kind'] = 'page'
        pages.append(rec)

# The old site showed no dates for the Safe Trails and History sections, so
# their listing pages are the only record of the intended order. Keep it.
ORDERS = {
    'safety': listing_order('park-and-trail/trail-safety.html'),
    'history': listing_order('park-and-trail/history-park-trail.html'),
}
for name, lst in (('news', news), ('safety', safety), ('history', history)):
    order = ORDERS.get(name, {})
    for i, r in enumerate(lst):
        r['order'] = order.get(r['path'], 1000 + i)
    lst.sort(key=lambda r: (r['order'], -r['legacy_id']))
    for i, r in enumerate(lst):
        r['order'] = i

# ---------------------------------------------------------------- documents
documents = docparse.parse(
    section_of(open(os.path.join(ROOT, 'volunteers/documents-forms.html'),
                    encoding='utf-8', errors='replace').read()), stage)

mbody = section_of(open(os.path.join(ROOT, 'volunteers/meetings.html'),
                        encoding='utf-8', errors='replace').read())
MONTHS = {m: i for i, m in enumerate(
    ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'], 1)}


def meeting_date(title, src):
    """A meeting's month comes from its title, else from the file name."""
    for s in (title, src):
        m = re.search(r'(\d{4})[._-](\d{1,2})[._-](\d{1,2})', s)
        if m:
            return f'{m.group(1)}-{int(m.group(2)):02d}-{int(m.group(3)):02d}'
        m = re.search(r'([A-Za-z]{3,9})\.?\s*,?\s*(20\d{2})', s)
        if m and m.group(1)[:3].lower() in MONTHS:
            return f'{m.group(2)}-{MONTHS[m.group(1)[:3].lower()]:02d}-01'
        m = re.search(r'(20\d{2})[._-](\d{1,2})', s)
        if m and 1 <= int(m.group(2)) <= 12:
            return f'{m.group(1)}-{int(m.group(2)):02d}-01'
        m = re.search(r'(20\d{2})', s)
        if m:
            return f'{m.group(1)}-01-01'
    return None


meetings, seen = [], set()
for d in docparse.parse(mbody, stage):
    if d['src'] in seen:
        continue
    seen.add(d['src'])
    t = d['title']
    meetings.append({
        'title': t, 'date': meeting_date(t, d['src']), 'src': d['src'],
        'kind': 'Annual Meeting' if 'annual' in t.lower() else 'Board Meeting',
        'note': d['note'],
    })
meetings.sort(key=lambda r: (r['date'] or ''), reverse=True)

json.dump({'pages': pages, 'news': news, 'safety': safety, 'history': history},
          open(OUT + '/sitedata.json', 'w'), indent=1)
# documents.json is curated by hand (the source page's markup is too broken to
# parse reliably); keep the generated version beside it for reference only.
json.dump(documents, open(OUT + '/documents.generated.json', 'w'), indent=1)
json.dump(meetings, open(OUT + '/meetings.json', 'w'), indent=1)

print(f'pages {len(pages)}  news {len(news)}  safety {len(safety)}  history {len(history)}')
print(f'documents {len(documents)}  meetings {len(meetings)}')
print(f'assets staged {len(staged)}  unfetchable {len(failed)}')
if failed:
    print('  missing:', ', '.join(sorted(failed)[:10]))
print('no article body:', ', '.join(skipped))
