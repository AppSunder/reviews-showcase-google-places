#!/usr/bin/env python3
"""Security regression tests against the running test site. Run by: scripts/ci integration

Every request handler is called by people who must be refused and, as a control, by one who may. A handler that is added without
being listed here fails the run.
"""
import glob, hashlib, html.parser, http.cookiejar, json, re, subprocess, sys, urllib.error, urllib.parse, urllib.request

BASE = 'http://localhost:8080'
PID = 'ChIJfakeTestPlace000000001'
KEY = 'SECRETKEY_zz91'
SQL = "1' OR '1'='1"
failures = []


def check(ok, message):
    if not ok:
        failures.append(message)


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None


class Client:
    def __init__(self, user=None):
        self.name = user or 'a logged out visitor'
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()), NoRedirect)
        if user:
            self.request('/wp-login.php')
            status, _ = self.request('/wp-login.php', {'log': user, 'pwd': 'test', 'testcookie': '1', 'wp-submit': 'Log In'})
            if status != 302:
                sys.exit('could not log in as ' + user)

    def request(self, path, data=None):
        body = urllib.parse.urlencode(data).encode() if data is not None else None
        request = urllib.request.Request(BASE + path, data=body, headers={'Referer': BASE + '/wp-admin/'})
        try:
            with self.opener.open(request, timeout=60) as response:
                self.location = response.headers.get('Location', '')
                return response.status, response.read().decode('utf-8', 'replace')
        except urllib.error.HTTPError as error:
            self.location = error.headers.get('Location', '')
            return error.code, error.read().decode('utf-8', 'replace')

    def nonce(self, action):
        return self.request('/wp-admin/admin-ajax.php?action=rsgp_test_nonce&for=' + action)[1]


def state(client):
    return json.loads(client.request('/wp-admin/admin-ajax.php?action=rsgp_test_state')[1])


def answered(name, status, body, changes):
    if changes:
        return status < 500 and not refused(status, body)
    try:
        answer = json.loads(body)
    except ValueError:
        return False
    return status == 200 and isinstance(answer, dict) and len(answer) > 0 and answer.get('status') == ANSWERS.get(name, 'success')


def refused(status, body):
    # A server error is a crash, not a refusal: with errors hidden it can look like an empty answer.
    if status >= 500:
        return False
    return status in (400, 403) or body.strip() in ('0', '-1', '') or any(s in body for s in (
        'have permission', 'Permission denied', 'Unable to call', 'Unable to save', 'link you followed has expired', '{"status":"failed"}'))


def wp(*args):
    run = subprocess.run(['docker', 'compose', '-f', 'tests/env/docker-compose.yml', 'run', '--rm', '-T', 'cli', 'wp', *args], capture_output=True, text=True)
    print(run.stdout.strip())
    check(run.returncode == 0, 'wp %s failed: %s' % (' '.join(args), run.stderr.strip()[-300:]))


def endpoints(ids):
    """name, fields, nonce field, nonce action, who may, whether it changes something"""
    admin = ('admin',)
    ajax = lambda name, data, field='grw_nonce', action='grw_wpnonce', may=admin, changes=False: (name, '/wp-admin/admin-ajax.php', [('action', name)] + data, field, action, may, changes)
    widget = [('pids[]', PID), ('options', '{"view_mode":"list"}')]
    return [
        ajax('grw_feeds', [], action='grw_block', may=('admin', 'editor_user')),
        ajax('grw_overview_ajax', [('place_id', '0')]),
        ajax('grw_place_autocomplete', [('input', 'cafe')]),
        ajax('grw_get_place', [('pid', PID)]),
        ajax('grw_theme_data', [('pids[]', PID)]),
        ajax('grw_theme_preview', widget),
        ajax('grw_hide_review', [('id', str(ids['review']))], field='grw_wpnonce', changes=True),
        ajax('grw_connect_google', [('id', PID), ('key', 'ANOTHER_KEY')], field='grw_wpnonce', changes=True),
        ajax('grw_place_settings', [('id', str(ids['place'])), ('local_img', '1'), ('photo', 'https://example.com/x.jpg')], changes=True),
        ajax('grw_theme_save', widget, changes=True),
        ajax('grw_theme_page', [('post_id', str(ids['feed']))], changes=True),
        ajax('grw_badge_save', [('pids[]', PID)], changes=True),
        ('grw_settings_save', '/wp-admin/admin-post.php?action=grw_settings_save', [('save', 'Save'), ('rsgp_freq_revs_upd', 'weekly')],
            'grw-form_nonce_save', 'grw-wpnonce_save', admin, True),
        ('rsgp_dismiss_health', '/wp-admin/admin-post.php?action=rsgp_dismiss_health&print=abc123', [], '_wpnonce', 'rsgp_dismiss_health', admin, False),
        ('rsgp_export_reviews', '/wp-admin/admin-post.php?action=rsgp_export_reviews', [], 'rsgp_nonce', 'rsgp_export_reviews', admin, False),
        ('rsgp_import_reviews', '/wp-admin/admin-post.php?action=rsgp_import_reviews', [], 'rsgp_nonce', 'rsgp_import_reviews', admin, False),
        ('rsgp_business_connect', '/wp-admin/admin-post.php?action=rsgp_business_connect', [], 'rsgp_nonce', 'rsgp_business', admin, False),
        ('rsgp_business_callback', '/wp-admin/admin-post.php?action=rsgp_business_callback', [('code', 'WRONG')], 'state', 'rsgp_business', admin, False),
        # Last: it removes the place the others work on.
        ajax('grw_delete_place', [('id', str(ids['place']))], changes=True),
    ]


PUBLIC = {'grw_reviews'}
# The status in the answer of a read only AJAX handler, where it is not success: Google's own, passed on, and one that has none.
ANSWERS = {'grw_place_autocomplete': 'OK', 'grw_overview_ajax': None}


def test_every_handler_is_listed():
    found, public = set(), set()
    for path in glob.glob('includes/**/*.php', recursive=True) + ['grw.php']:
        code = open(path, encoding='utf-8').read()
        for hook, name in re.findall(r"""add_action\(\s*['"](wp_ajax_nopriv_|wp_ajax_|admin_post_nopriv_|admin_post_)(\w+)['"]""", code):
            (public if 'nopriv' in hook else found).add((hook.replace('nopriv_', ''), name))
        check(not re.search(r"""['"](?:wp_ajax_|admin_post_)\w*['"]\s*\.""", code), path + ' builds a handler name at run time, which these tests cannot see')
        check('register_rest_route' not in code, path + ' adds a REST route: add it to the security tests')
    # By hook as well as name: the same name on the other hook is another way in.
    listed = {('admin_post_' if 'admin-post' in e[1] else 'wp_ajax_', e[0]) for e in endpoints({'review': 0, 'place': 0, 'feed': 0})}
    listed |= {('wp_ajax_', name) for name in PUBLIC}
    check(found == listed, 'handlers not covered: %s, listed but gone: %s' % (sorted(found - listed), sorted(listed - found)))
    check(public == {('wp_ajax_', name) for name in PUBLIC}, 'handlers open to logged out visitors: %s' % sorted(public))


def test_who_may_call_what(clients):
    admin = clients['admin']
    for name, path, data, field, action, may, changes in endpoints(state(admin)):
        attempts = [(c, c.nonce(action), 'a valid nonce') for who, c in clients.items() if who not in may]
        attempts += [(admin, None, 'no nonce'), (admin, 'abcdef1234', 'a wrong nonce')]
        for client, nonce, how in attempts:
            before = state(admin)['hash']
            status, body = client.request(path, data + ([(field, nonce)] if nonce else []))
            check(refused(status, body), '%s: not refused for %s with %s (%s %s)' % (name, client.name, how, status, body[:150]))
            check(state(admin)['hash'] == before, '%s: %s with %s changed something' % (name, client.name, how))
        for who in may:
            before = state(admin)['hash']
            status, body = clients[who].request(path, data + [(field, clients[who].nonce(action))])
            worked = (status == 200 and '"format":"rsgp-reviews"' in body and KEY not in body) if name == 'rsgp_export_reviews' else status == 302 if 'admin-post' in path else answered(name, status, body, changes)
            check(worked, '%s: the control call by %s did not work (%s %s)' % (name, who, status, body[:200]))
            if changes:
                check(state(admin)['hash'] != before, '%s: the control call changed nothing, so the refusals prove nothing (answer: %s)' % (name, body[:300]))
    # A nonce from one settings form does not authorise another's action.
    before = state(admin)['hash']
    status, body = admin.request('/wp-admin/admin-post.php?action=grw_settings_save', [('remove_data', 'Enable'), ('grw-form_nonce_remove_data', admin.nonce('grw-wpnonce_save'))])
    check(status != 302 and state(admin)['hash'] == before, 'a nonce for the Save form switched on data removal')


class Markup(html.parser.HTMLParser):
    def __init__(self):
        super().__init__()
        self.holes, self.textareas, self.in_textarea = [], [], False

    def handle_starttag(self, tag, attrs):
        if tag == 'textarea':
            self.in_textarea = True
            self.textareas.append('')
        if tag.startswith('zzx'):
            self.holes.append('<%s>' % tag)
        for name, value in attrs:
            value = value or ''
            if 'zzx' in name or (name.startswith('on') and 'zzx' in value) or (name in ('href', 'src', 'action', 'formaction') and value.strip().lower().startswith('javascript:') and 'zzx' in value):
                self.holes.append('<%s %s="%s">' % (tag, name, value[:60]))

    def handle_endtag(self, tag):
        if tag == 'textarea':
            self.in_textarea = False

    def handle_data(self, data):
        if self.in_textarea:
            self.textareas[-1] += data


def parse(text):
    markup = Markup()
    markup.feed(text)
    return markup


def clean(where, text):
    holes = parse(text).holes
    check(not holes, '%s: unescaped %s' % (where, holes[:3]))


def test_hostile_data_and_the_key(clients):
    wp('eval-file', '/var/www/rsgp-tests/security/hostile.php')
    admin, anon = clients['admin'], clients['anon']
    ids = state(admin)
    front = [p['path'] for p in json.load(open('out/e2e-pages.json'))] + ['/wp-admin/admin-ajax.php?action=grw_reviews&id=%d' % ids['badge']]
    for path in front:
        status, body = anon.request(path)
        check(status == 200, '%s answered %s' % (path, status))
        check('zzx' in body or 'rating' in path, '%s does not show the test data, so it proves nothing' % path)
        clean(path, body)
        check(KEY not in body, '%s shows the API key to a visitor' % path)

    pages = ['grw', 'grw-places', 'grw-badge', 'grw-badge&grw_feed_id=%d' % ids['badge'], 'grw-widget', 'grw-widget&grw_feed_id=%d' % ids['feed'],
             'grw-settings', 'grw-settings&grw_tab=advance', 'grw-support', 'grw-support&grw_tab=advance']
    admin_paths = ['/wp-admin/admin.php?page=' + p for p in pages] + ['/wp-admin/edit.php?post_type=rsgp_feed', '/wp-admin/widgets.php', '/wp-admin/post-new.php?post_type=page']
    for path in admin_paths:
        status, body = admin.request(path)
        if status in (301, 302):
            continue
        check(status == 200, '%s answered %s' % (path, status))
        clean(path, body)
        check(not any(KEY in t for t in parse(body).textareas), '%s puts the API key in the debug report' % path)

    for action, extra in (('grw_theme_preview', [('admin', '1'), ('post_id', str(ids['feed']))]), ('grw_theme_data', [('post_id', str(ids['badge']))])):
        status, body = admin.request('/wp-admin/admin-ajax.php', [('action', action), ('pids[]', PID), ('grw_nonce', admin.nonce('grw_wpnonce'))] + extra)
        result = json.loads(body)['result']
        parts = [result.get('html', '')] + list(result.get('themes', {}).values())
        if action == 'grw_theme_data':
            popups = [result['badge']['popup'], result['badge']['popup_anonym']]
            check(all('zzx' in popup for popup in popups), 'a badge popup does not show the test data, so it proves nothing')
            parts += popups
        for html_part in parts:
            clean(action, html_part)
        check(KEY not in body, action + ' returns the API key')

    editor = clients['editor_user']
    for path in ('/wp-admin/edit.php?post_type=rsgp_feed', '/wp-admin/post-new.php?post_type=page', '/wp-admin/post-new.php'):
        check(KEY not in editor.request(path)[1], '%s shows the API key to an editor' % path)
    for path in ('/?rest_route=/wp/v2/types', '/?rest_route=/wp/v2/search&search=zzx', '/?rest_route=/wp/v2/settings', '/?rest_route=/wp/v2/pages', '/?s=zzx', '/?feed=rss2'):
        status, body = anon.request(path)
        check(KEY not in body, path + ' shows the API key')
    check(anon.request('/?rest_route=/wp/v2/pages')[0] == 200, 'the REST API is not answering, so the checks above prove nothing')
    check(anon.request('/?rest_route=/wp/v2/rsgp_feed')[0] == 404, 'widgets are readable over the REST API')


def test_injection(clients):
    admin, anon = clients['admin'], clients['anon']
    q = urllib.parse.quote(SQL)
    for client, path, data in (
        (anon, '/wp-admin/admin-ajax.php?action=grw_reviews&id=' + q, None),
        (anon, '/wp-admin/admin-ajax.php?action=grw_reviews&id=-1', None),
        (admin, '/wp-admin/admin.php?page=grw-widget&grw_place_id=' + q, None),
        (admin, '/wp-admin/admin.php?page=grw-widget&grw_feed_id=' + q, None),
        (admin, '/wp-admin/admin-ajax.php', [('action', 'grw_theme_preview'), ('pids[]', SQL), ('options', json.dumps({'view_mode': SQL, 'sort': SQL, 'min_filter': SQL})), ('grw_nonce', admin.nonce('grw_wpnonce'))]),
        (admin, '/wp-admin/admin-ajax.php', [('action', 'grw_get_place'), ('pid', SQL), ('lang', SQL), ('grw_nonce', admin.nonce('grw_wpnonce'))]),
    ):
        status, body = client.request(path, data)
        check(status < 500, '%s %s answered %s' % (path, data and data[0][1], status))
        check('database error' not in body, path + ' raised a database error')
        if path.endswith('grw_reviews&id=-1'):
            check(status == 404, 'a negative widget id must answer 404, not %s' % status)
    check(state(admin)['review'] > 0, 'the reviews are gone')


def test_signing_in_to_a_business_profile(clients):
    admin = clients['admin']
    path, page = '/wp-admin/admin-post.php?action=', '/wp-admin/admin.php?page=grw-settings&grw_tab=google'
    save = lambda action, data: admin.request(path + 'grw_settings_save&grw_tab=google', data + [('grw-form_nonce_' + action, admin.nonce('grw-wpnonce_' + action))])
    save('save_business', [('save_business', 'Save'), ('rsgp_business_client_id', 'TEST_CLIENT'), ('rsgp_business_client_secret', 'TEST_SECRET')])
    check('TEST_SECRET' not in admin.request(page)[1], 'the client secret is on the settings page')
    admin.request(path + 'rsgp_business_connect', [('rsgp_nonce', admin.nonce('rsgp_business'))])
    to = urllib.parse.urlsplit(admin.location)
    sent = dict(urllib.parse.parse_qsl(to.query))
    check(to.netloc == 'accounts.google.com' and sent.get('client_id') == 'TEST_CLIENT', 'not sent to Google: ' + admin.location)
    check('TEST_SECRET' not in admin.location, 'the client secret went into the address')
    back = urllib.parse.urlsplit(sent.get('redirect_uri', ''))
    check(back.path + '?' + back.query == path + 'rsgp_business_callback', 'Google would send people back to ' + sent.get('redirect_uri', 'nowhere'))
    answer = lambda state: admin.request(path + 'rsgp_business_callback&' + urllib.parse.urlencode({'code': 'TEST_CODE', 'state': state}))
    check(answer('abcdef1234')[0] == 403 and 'Connected.' not in admin.request(page)[1], 'an answer nobody asked for was accepted')
    answer(sent.get('state', ''))
    body = admin.request(page)[1]
    check('Reviews are read for: ' in body and 'no place on this site' not in body, 'not connected after signing in')
    check('TEST_REFRESH' not in body + admin.request('/wp-admin/admin.php?page=grw-support')[1], 'the access is on a page')
    save('business_access', [('business_disconnect', 'Disconnect')])
    check('Reviews are read for: ' not in admin.request(page)[1], 'still connected')


def main():
    clients = {'anon': Client(), 'subscriber_user': Client('subscriber_user'), 'editor_user': Client('editor_user'), 'admin': Client('admin')}
    # Hostile data first: the handler tests below end by deleting the place.
    for name, test in (
        ('every request handler is listed', lambda: test_every_handler_is_listed()),
        ('hostile data is escaped and the key stays private', lambda: test_hostile_data_and_the_key(clients)),
        ('injection strings are harmless', lambda: test_injection(clients)),
        ('signing in to a Business Profile works, and only when asked for', lambda: test_signing_in_to_a_business_profile(clients)),
        ('only the right people can call each handler', lambda: test_who_may_call_what(clients)),
    ):
        before = len(failures)
        try:
            test()
        except Exception as error:
            failures.append('%s: %r' % (name, error))
        print('%s %s' % ('PASS' if len(failures) == before else 'FAIL', name))
    if failures:
        print('\n%d failure(s):\n  %s' % (len(failures), '\n  '.join(failures)))
        sys.exit(1)


main()
