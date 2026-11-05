#!/usr/bin/env bash
# Re-crawl littlemiamistatepark.org and regenerate the import JSON.
#
#   cd import/crawl && ./mirror.sh
#
# import/assets/ is not in git — it is 245 MB of the old site's PDFs and
# photos. This rebuilds it, along with sitedata.json and meetings.json.
# documents.json is curated by hand and is NOT overwritten (the source page's
# markup is too broken to parse; see CONVERSION.md).
set -euo pipefail
cd "$(dirname "$0")"

SITE=littlemiamistatepark.org

# 1. The pages the navigation reaches, plus every file they reference.
wget --mirror --no-parent --adjust-extension -e robots=off --no-verbose \
  --reject-regex '(/administrator/|/component/|/index.php\?|\?filter_tag|\?start=|/cache/|/media/|/templates/|/modules/)' \
  --domains "$SITE" --level=6 --wait=0.2 --tries=2 --timeout=30 \
  --user-agent="Mozilla/5.0" -P mirror "https://$SITE/"

# 2. The news pagination, which the mirror above skips, to find article URLs.
mkdir -p pager feeds
for s in $(seq 0 3 60); do
  curl -s -A "Mozilla/5.0" -o "pager/p$s.html" \
    "https://$SITE/?filter_tag%5B0%5D=&start=$s"
done

# 3. The RSS feed carries publication dates for the News section. (The full
#    set of dates now comes from import/joomla-content.json instead; this is
#    kept because it cross-checks them.)
for s in $(seq 0 3 54); do
  curl -s -A "Mozilla/5.0" -o "feeds/f$s.xml" \
    "https://$SITE/?format=feed&type=rss&start=$s"
done

# 4. Fetch each article found in the pagination: the mirror never links to
#    most of them.
python3 - <<'PY' > urls.txt
import re, glob
arts = set()
for f in glob.glob('pager/*.html'):
    h = open(f, encoding='utf-8', errors='replace').read()
    arts |= set(re.findall(r'href="(/\d+-[^"#?]+|/2-uncategorised/[^"#?]+)"', h))
print('\n'.join('https://littlemiamistatepark.org' + a for a in sorted(arts)))
PY
wget -i urls.txt -e robots=off --adjust-extension --no-verbose --force-directories \
  --no-host-directories -P "mirror/$SITE" --user-agent="Mozilla/5.0" \
  --wait=0.2 --tries=2 --timeout=30

python3 -I -c "import sys; sys.path.insert(0, '.'); exec(open('extract.py').read())"
echo "CRAWL DONE"
