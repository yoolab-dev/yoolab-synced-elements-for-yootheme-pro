"""Synced Elements on Joomla, end to end over HTTP.

Needs a throwaway local site with YOOtheme Pro as the default template and this plugin enabled:

    python3 -I tests/e2e/joomla.py <root url> <database container> <compose file with the admin password>

It creates articles, a module and users in that site and leaves them there (titles start with "E2E").
"""
import base64
import hashlib
import http.cookiejar
import json
import re
import subprocess
import sys
import time
import urllib.error
import urllib.parse
import urllib.request

ROOT, DB, COMPOSE = sys.argv[1].rstrip('/'), sys.argv[2], sys.argv[3]
ADMIN = ROOT + '/administrator/index.php'
SCREEN = ADMIN + '?option=com_ajax&plugin=syncel&group=system&format=html'
CONVERT = ADMIN + '?option=com_ajax&p=syncel/convert'
RUN = str(int(time.time()))
failed = 0


def check(name, ok, detail=''):
    global failed
    failed += not ok
    print(('ok   ' if ok else 'FAIL ') + name + ('' if ok else f'  {str(detail)[:600]}'))


def db(sql):
    cmd = ['docker', 'exec', '-i', DB, 'mariadb', '-uapp', '-papp-local', '-N', '--raw', 'joomla']
    return subprocess.run(cmd, input=sql, capture_output=True, text=True, check=True).stdout.strip()


def quote(s):
    return "'" + s.replace('\\', '\\\\').replace("'", "''") + "'"


class Client:
    def __init__(self):
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        self.token = ''

    def go(self, url, data=None, headers=None):
        if isinstance(data, dict):
            data = urllib.parse.urlencode(data).encode()
        try:
            r = self.op.open(urllib.request.Request(url, data, headers or {}), timeout=40)
        except urllib.error.HTTPError as e:
            r = e
        return r.status, r.geturl(), r.read().decode('utf8', 'replace')

    def login(self, user, password):
        page = self.go(ADMIN)[2]
        token = re.search(r'name="([0-9a-f]{32})" value="1"', page).group(1)
        page = self.go(ADMIN, {'username': user, 'passwd': password, 'option': 'com_login', 'task': 'login', token: 1})[2]
        found = re.search(r'"csrf\.token":"([0-9a-f]{32})"', page)
        self.token = found.group(1) if found else ''
        return self

    def convert(self, body, token=None):
        headers = {'Content-Type': 'application/json', 'Accept': 'application/json'}
        if token != '':
            headers['X-XSRF-Token'] = token or self.token
        return self.go(CONVERT, json.dumps(body).encode(), headers)


def article(title, layout, catid, state=1, access=1):
    alias = re.sub(r'[^a-z0-9]+', '-', title.lower())
    text = '<!-- ' + json.dumps(layout, separators=(',', ':')) + ' -->'
    db("insert into joom_content (title,alias,introtext,`fulltext`,state,catid,created,created_by,modified,publish_up,images,urls,attribs,metadata,metakey,metadesc,access,language) "
       f"select {quote(title)},{quote(alias)},'',{quote(text)},{state},{catid},now(),min(id),now(),now(),'{{}}','{{}}','{{}}','{{}}','','',{access},'*' from joom_users")
    new = int(db(f"select max(id) from joom_content where alias={quote(alias)}"))
    # Only an article with a workflow stage shows up on the site.
    db(f"insert into joom_workflow_associations (item_id,stage_id,extension) values ({new},1,'com_content.article')")
    return new


def page(*elements):
    column = {'type': 'column', 'children': list(elements)}
    return {'type': 'layout', 'children': [{'type': 'section', 'children': [{'type': 'row', 'children': [column]}]}]}


def instance(block):
    return {'type': 'syncel_block', 'props': {'block': block}}


def headline(text, **node):
    return {'type': 'headline', 'props': {'content': text}, **node}


def view(client, article_id):
    return client.go(f'{ROOT}/index.php?option=com_content&view=article&id={article_id}')


def save(client, article_id, layout):
    """Save a page layout through YOOtheme's own route, as the customizer calls it."""
    stored = db(f'select concat(`fulltext`,introtext) from joom_content where id={article_id}')
    body = {'id': article_id, 'content': layout, 'collision': {'contentHash': hashlib.md5(stored.encode()).hexdigest()}}
    payload = json.dumps({'page': base64.b64encode(json.dumps(body).encode()).decode()}).encode()
    status, _, text = client.go(ADMIN + '?option=com_ajax&p=page', payload, {'Content-Type': 'application/json', 'X-XSRF-Token': client.token})
    return status == 200 and 'hasCollision' not in text, (status, text)


def count():
    return int(db('select count(*) from joom_content'))


password = re.search(r'JOOMLA_ADMIN_PASSWORD:\s*(\S+)', open(COMPOSE, encoding='utf8').read()).group(1).strip('"\'')
admin, guest = Client().login('admin', password), Client()
public = int(db("select id from joom_categories where alias='uncategorised' and extension='com_content'"))
check('admin login', admin.token != '')

# --- library screen -------------------------------------------------------------------------
status, _, body = admin.go(SCREEN)
check('library screen', status == 200 and 'New synced element' in body and 'PLG_SYSTEM_SYNCEL' not in body and '_QQ_' not in body, (status, body[-500:]))
check('menu entry under Components', 'plugin=syncel' in admin.go(ADMIN + '?option=com_content&view=articles')[2])
status, url, body = guest.go(SCREEN)
check('visitor refused', 'New synced element' not in body, status)

before = count()
admin.go(SCREEN, {'syncel_action': 'new', 'syncel_title': 'E2E no token'})
check('create without token refused', count() == before)

# --- create ----------------------------------------------------------------------------------
status, url, body = admin.go(SCREEN, {'syncel_action': 'new', 'syncel_title': f'E2E <b>block</b> {RUN}', admin.token: 1})
category = int(json.loads(db("select params from joom_extensions where element='syncel'"))['category'])
row = db(f"select id,state,access,title,alias from joom_content where catid={category} order by id desc limit 1").split('\t')
block = int(row[0])
check('category created and remembered', category > 0 and db(f"select access from joom_categories where id={category}") == '3')
check('block is an unpublished, restricted article', row[1:3] == ['0', '3'], row)
query = urllib.parse.parse_qs(urllib.parse.urlsplit(url).query)
check('opens in the builder', status == 200 and query.get('p') == ['customizer'] and query.get('section') == ['builder'], url)
check('the builder gets the library screen as return address', 'plugin=syncel' in query.get('return', [''])[0], query)
admin.go(SCREEN, {'syncel_action': 'new', 'syncel_title': f'E2E <b>block</b> {RUN}', admin.token: 1})
check('two blocks may share a name', db(f"select count(*) from joom_content where catid={category} and title like '%{RUN}'") == '2')
check('one category only', db("select count(*) from joom_categories where note like 'Yoolab Synced Elements%'") == '1')

# --- convert route --------------------------------------------------------------------------
node = headline(f'converted{RUN}')
status, _, body = admin.convert({'node': node, 'title': f'  E2E   converted {RUN} '})
made = json.loads(body) if status == 200 else {}
check('convert', status == 200 and made.get('title') == f'E2E converted {RUN}', (status, body))
converted = made.get('id', 0)
check('convert stores an unpublished block', db(f'select concat(state,access,catid) from joom_content where id={converted}') == f'03{category}')
before = count()
for name, client, body, token, expected in [
    ('without token', admin, {'node': node}, '', (400, 401, 403)),
    ('with a wrong token', admin, {'node': node}, '0' * 32, (400, 401, 403)),
    ('by a visitor', guest, {'node': node}, None, (400, 401, 403)),
    ('of the page itself', admin, {'node': page()}, None, (400,)),
    ('of an instance', admin, {'node': instance(1)}, None, (400,)),
    ('of text', admin, {'node': 'headline'}, None, (400,)),
    ('of a bad type', admin, {'node': {'type': '<img src=x>'}}, None, (400,)),
    ('too large', admin, {'node': headline('x' * 1000100)}, None, (400,)),
]:
    status, _, text = client.convert(body, token if token is not None else (client.token or '1' * 32))
    check(f'convert refused: {name}', status in expected, (status, text))
check('nothing stored by refused calls', count() == before)

# --- render ---------------------------------------------------------------------------------
dynamic = article(f'E2E dynamic {RUN}', page(headline('x', source={'query': {'name': 'article'}, 'props': {'content': {'name': 'title', 'filters': {'before': 'HOST='}}}})), category, 0, 3)
draft = article(f'E2E draft {RUN}', page(headline(f'draft{RUN}')), public, 0)
special = article(f'E2E special {RUN}', page(headline(f'special{RUN}')), public, 1, 3)
trashed = article(f'E2E trashed {RUN}', page(headline(f'trashed{RUN}')), category, -2, 3)
host = article(f'E2E host {RUN}', page(*map(instance, (converted, dynamic, draft, special, trashed, 99999999))), public)
other = article(f'E2E other {RUN}', page(instance(dynamic)), public)
status, _, body = view(guest, host)
check('visitor sees the block', status == 200 and f'converted{RUN}' in body, status)
check('dynamic content uses the host page', f'HOST=E2E host {RUN}' in body and f'HOST=E2E other {RUN}' in view(guest, other)[2])
check('foreign, restricted and trashed articles are refused', not re.search(f'(draft|special|trashed){RUN}', body.split('<main')[-1]))
check('a block has no page of its own', view(guest, converted)[0] == 404)

# --- detach ---------------------------------------------------------------------------------
loose = article(f'E2E detach {RUN}', page(instance(dynamic), instance(converted)), public)
marked = instance(dynamic)
marked['props']['detach'] = True
check('page with a detached instance saved', *save(admin, loose, page(marked, instance(converted))))
stored = db(f'select `fulltext` from joom_content where id={loose}')
check('detach stores a copy and keeps the other instance', '"fragment"' in stored and 'HOST=' in stored and stored.count('syncel_block') == 1 and '"detach"' not in stored, stored)
source = db(f'select `fulltext` from joom_content where id={dynamic}')
db(f"update joom_content set `fulltext`=replace(`fulltext`,'HOST=','NEW=') where id={dynamic}")
check('the copy keeps its dynamic content and no longer follows the block', f'HOST=E2E detach {RUN}' in view(guest, loose)[2] and f'NEW=E2E other {RUN}' in view(guest, other)[2])
db(f'update joom_content set `fulltext`={quote(source)} where id={dynamic}')
line = next((r for r in admin.go(SCREEN)[2].split('<tr>') if f'#{dynamic}<' in r), '')
check('used in: the detached page is gone', f'E2E other {RUN}' in line and f'E2E detach {RUN}' not in line, line)

# --- used in, duplicate, trash ----------------------------------------------------------------
fragment = {'type': 'fragment', 'children': [{'type': 'row', 'children': [{'type': 'column', 'children': [instance(converted)]}]}]}
db("insert into joom_modules (title,note,content,ordering,position,published,module,access,showtitle,params,client_id,language) "
   f"values ({quote(f'E2E module {RUN}')},'',{quote(json.dumps(fragment, separators=(',', ':')))},0,'',0,'mod_yootheme_builder',1,0,'{{}}',0,'*')")
db(f'update joom_content set title={quote(f"E2E <b>block</b> {RUN}")} where id={block}')
body = admin.go(SCREEN)[2]
line = next((r for r in body.split('<tr>') if f'#{converted}<' in r), '')
check('used in: article and module', f'E2E host {RUN}' in line and f'Module: E2E module {RUN}' in line, line)
check('titles are escaped', f'E2E &lt;b&gt;block&lt;/b&gt; {RUN}' in body and f'<b>block</b> {RUN}' not in body)

admin.go(SCREEN, {'syncel_action': 'duplicate', 'syncel_block': converted, admin.token: 1})
copy = db(f"select id from joom_content where title={quote(f'E2E converted {RUN} (copy)')} and state=0 and catid={category}")
check('duplicate', copy != '' and db(f'select count(distinct `fulltext`) from joom_content where id in ({copy},{converted})') == '1')
before = count()
admin.go(SCREEN, {'syncel_action': 'duplicate', 'syncel_block': special, admin.token: 1})
admin.go(SCREEN, {'syncel_action': 'trash', 'syncel_block': special, admin.token: 1})
check('an article that is no block cannot be duplicated or trashed here', count() == before and db(f'select state from joom_content where id={special}') == '1')

db(f'update joom_content set state=1 where id={converted}')
body = admin.go(SCREEN)[2]
check('a published block is flagged', 'can also appear by itself' in body)
db(f'update joom_content set state=0 where id={converted}')

body = admin.go(f'{SCREEN}&syncel_trash={converted}')[2]
check('trash asks first and shows the places', 'to the trash?' in body and f'E2E host {RUN}' in body and db(f'select state from joom_content where id={converted}') == '0')

params = db("select params from joom_extensions where element='com_content' and type='component'")
db(f"update joom_extensions set params={quote(json.dumps({**json.loads(params), 'workflow_enabled': '1'}))} where element='com_content' and type='component'")
try:
    status, _, body = admin.go(SCREEN, {'syncel_action': 'trash', 'syncel_block': converted, admin.token: 1})
    check('trash refused by a workflow is explained', status == 200 and 'uses workflows' in body and db(f'select state from joom_content where id={converted}') == '0', status)
    admin.go(SCREEN, {'syncel_action': 'new', 'syncel_title': f'E2E workflow {RUN}', admin.token: 1})
    check('create with workflows on', db(f"select state from joom_content where title='E2E workflow {RUN}'") == '0')
finally:
    db(f"update joom_extensions set params={quote(params)} where element='com_content' and type='component'")

# --- caches: a block change must reach pages in Joomla's page cache ---------------------------
db("update joom_extensions set enabled=1 where element='cache' and folder='system'")
try:
    view(guest, host)
    db(f"update joom_content set `fulltext`=replace(`fulltext`,'converted{RUN}','changed{RUN}') where id={converted}")
    cached = f'converted{RUN}' in view(guest, host)[2]
    check('page cache was in use (control)', cached)
    check('block saved in the builder', *save(admin, converted, page(headline(f'saved{RUN}'))))
    check('page cache purged after the save', f'saved{RUN}' in view(guest, host)[2])
    body = admin.go(SCREEN, {'syncel_action': 'trash', 'syncel_block': converted, admin.token: 1})[2]
    check('moved to the trash', 'moved to the trash' in body and db(f'select state from joom_content where id={converted}') == '-2')
    body = view(guest, host)[2]
    check('page cache purged after the trash', not re.search(f'(converted|changed|saved){RUN}', body))
finally:
    db("update joom_extensions set enabled=0 where element='cache' and folder='system'")

# --- rights ---------------------------------------------------------------------------------
# A manager is no super user, but Joomla lets managers edit templates: that is YOOtheme's own rule
# for opening the customizer. Then the same user without that right.
hashed = db("select password from joom_users where username='admin'")
db(f"insert into joom_users (name,username,email,password,registerDate,params) values ('E2E','e2e{RUN}','e2e{RUN}@example.test',{quote(hashed)},now(),'{{}}')")
db(f"insert into joom_user_usergroup_map select id,6 from joom_users where username='e2e{RUN}'")
manager = Client().login(f'e2e{RUN}', password)
check('manager may use the screen and convert', 'New synced element' in manager.go(SCREEN)[2] and manager.convert({'node': node})[0] == 200)

rules = db("select rules from joom_assets where name='com_templates'")
denied = json.loads(rules) if rules.startswith('{') else {}
denied.setdefault('core.edit', {})['6'] = 0
db(f"update joom_assets set rules={quote(json.dumps(denied))} where name='com_templates'")
try:
    check('without template rights: screen refused', 'New synced element' not in manager.go(SCREEN)[2])
    check('without template rights: no menu entry', 'plugin=syncel' not in manager.go(ADMIN + '?option=com_content&view=articles')[2])
    before = count()
    status, _, text = manager.convert({'node': node})
    check('without template rights: convert refused', status == 403 and count() == before, (status, text))
finally:
    db(f"update joom_assets set rules={quote(rules)} where name='com_templates'")

rules = db("select rules from joom_assets where name='com_content'")
denied = json.loads(rules) if rules.startswith('{') else {}
denied.setdefault('core.create', {})['6'] = 0
db(f"update joom_assets set rules={quote(json.dumps(denied))} where name='com_content'")
try:
    before = count()
    status, _, text = manager.convert({'node': node})
    page_ = manager.go(SCREEN)[2]
    manager.go(SCREEN, {'syncel_action': 'new', 'syncel_title': 'E2E refused', manager.token: 1})
    check('without the right to create articles: list only', 'Used in' in page_ and 'New synced element' not in page_ and status == 403 and count() == before, (status, text))
finally:
    db(f"update joom_assets set rules={quote(rules)} where name='com_content'")

print(f'\n{failed} failed')
sys.exit(1 if failed else 0)
