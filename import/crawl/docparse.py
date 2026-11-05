"""Walk the Documents & Forms page in document order: titles sit BEFORE the
link, the link text is the revision date. Categories are green 12pt spans."""
import re, html
from html.parser import HTMLParser

DOC_EXT = ('.pdf', '.doc', '.docx', '.xls', '.xlsx', '.ppt', '.pptx')

CATEGORIES = [
    'Documents', 'Tax Documents', 'Policies', 'Volunteer Agreement Forms',
    'Brochure', 'Counting Program', 'Equipment Inventories', 'Manuals',
    'Native Plants Recommended for Planting in Scenic River Corridors',
    'Invasive Plant Control', 'Original Trail Plan Maps',
]
CATMAP = {re.sub(r'[^a-z]', '', c.lower()): c for c in CATEGORIES}

# "2022.06.05", "2015.08.18, MDresch", "2-2022", "2019.08.pdf, JSlater", "2023"
DATEISH = re.compile(r'^\s*\(?\d{1,4}[.\-/]?\d{0,2}[.\-/]?\d{0,4}\)?\s*(?:,.*)?$|^\s*\d{4}\s*$|\.pdf', re.I)


class Walker(HTMLParser):
    """Emit ('text', str) and ('link', href, text) tokens in document order."""

    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.tokens = []
        self.a_href = None
        self.a_text = []

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag == 'a':
            self.a_href = a.get('href', '')
            self.a_text = []
        elif tag == 'br':
            self.tokens.append(('break',))

    def handle_endtag(self, tag):
        if tag == 'a' and self.a_href is not None:
            self.tokens.append(('link', self.a_href, ''.join(self.a_text)))
            self.a_href, self.a_text = None, []
        elif tag in ('p', 'div', 'li', 'tr', 'h1', 'h2', 'h3', 'h4'):
            self.tokens.append(('break',))

    def handle_data(self, data):
        if self.a_href is not None:
            self.a_text.append(data)
        else:
            self.tokens.append(('text', data))


def clean(s):
    return re.sub(r'\s+', ' ', s.replace(' ', ' ')).strip()


def parse(body, stage):
    w = Walker()
    w.feed(body)
    out, cat, run = [], None, []

    def take_run():
        """The accumulated plain text since the last link/break, as a title."""
        t = clean(''.join(run))
        run.clear()
        return t.strip(' -–:')

    for tok in w.tokens:
        if tok[0] == 'text':
            run.append(tok[1])
            key = re.sub(r'[^a-z]', '', clean(''.join(run)).lower())
            if key in CATMAP:
                cat = CATMAP[key]
                run.clear()
        elif tok[0] == 'break':
            # A break ends a title run only if it had no link after it.
            take_run()
        else:
            href, text = tok[1], clean(tok[2])
            if not href.lower().split('?')[0].endswith(DOC_EXT):
                run.clear()
                continue
            name = stage(href)
            if not name:
                continue
            before = take_run()
            if text and not DATEISH.match(text):
                title, note = text, before
            else:
                title, note = before, text
            if not title:
                title = re.sub(r'[-_.]+', ' ', href.rsplit('/', 1)[-1].rsplit('.', 1)[0]).strip().title()
            out.append({'title': title[:250], 'category': cat, 'src': name, 'note': note[:120]})
    return out
