#!/usr/bin/env python3
"""Performance benchmark for the Travel Agency site (no external dependencies).

Modes:
  browser (default)  Loads each page in headless Chrome via CDP with the cache
                       disabled and reports medians of TTFB, FCP, LCP, CLS,
                       transfer size, request count, DOM nodes and JS time.
  --http               Raw HTTP requests (http.client) against the same pages:
                       TTFB min/median/max, total time, gzip size and whether
                       CSS/JS assets are actually compressed.

Examples:
  python3 tools/perf-benchmark.py --base-url http://localhost:10009 --runs 5
  python3 tools/perf-benchmark.py --base-url http://localhost:10009 --http --runs 7
  python3 tools/perf-benchmark.py --mobile --cpu-throttle 4 --runs 3
  python3 tools/perf-benchmark.py --admin --login-url http://localhost:10009/tmp-admin-login.php

`--admin` uses a temporary login helper (never committed) that calls
wp_set_auth_cookie() and redirects to wp-admin, because the local site has
FORCE_SSL_ADMIN and accepts admin cookies only from the browser flow.

Exit code is 0 when no page produced JS errors, 1 otherwise.
"""
import argparse
import base64
import http.client
import json
import os
import shutil
import socket
import statistics
import struct
import subprocess
import sys
import tempfile
import time
import urllib.parse
import urllib.request


PUBLIC_PAGES = [
    ("Inicio", "/"),
    ("Tours (archivo)", "/tour/"),
    ("Tour (galería + horarios)", "/tour/caminata-al-volcan-arenal-y-aguas-termales/"),
    ("Tour (extras + mapa)", "/tour/retiro-de-yoga-en-la-montana/"),
    ("Alojamientos (archivo)", "/accommodation/"),
    ("Alojamiento (ficha)", "/accommodation/hotel-las-rosas/"),
    ("Transporte (archivo)", "/transport/"),
    ("Directorio de agencias", "/agency/"),
    ("Búsqueda (?s=volcan)", "/?s=volcan"),
    ("Destinos", "/destinos/"),
    ("Centro de soporte", "/centro-de-soporte/"),
    ("Artículo de ayuda", "/soporte/reserva-pendiente-que-hago/"),
    ("Blog", "/blog/"),
    ("Checkout", "/checkout/"),
    ("Login", "/wp-login.php"),
]

ADMIN_PAGES = [
    ("Admin: Escritorio", "/wp-admin/"),
    ("Admin: Posts (core)", "/wp-admin/edit.php"),
    ("Admin: Panel viajes", "/wp-admin/admin.php?page=travel-platform"),
    ("Admin: Reservas", "/wp-admin/admin.php?page=tap-bookings"),
    ("Admin: Agencias", "/wp-admin/admin.php?page=tap-agencies"),
    ("Admin: Reportes", "/wp-admin/admin.php?page=tap-reports"),
    ("Admin: Analytics", "/wp-admin/admin.php?page=tap-analytics"),
    ("Admin: Facturas", "/wp-admin/admin.php?page=tap-invoices"),
    ("Admin: Ajustes", "/wp-admin/admin.php?page=tap-settings"),
    ("Admin: Tours (lista)", "/wp-admin/edit.php?post_type=tap_tour"),
]

ASSET_PATHS = [
    "/wp-content/plugins/travel-agency-platform/assets/css/public.css",
    "/wp-content/plugins/travel-agency-platform/assets/js/public.js",
    "/wp-content/plugins/travel-agency-platform/assets/js/admin.js",
    "/wp-content/plugins/travel-agency-platform/assets/js/chart.umd.min.js",
    "/wp-includes/js/jquery/jquery.min.js",
    "/wp-includes/js/zxcvbn.min.js",
    "/wp-content/themes/travel-agency-theme/style.css",
    "/wp-content/themes/travel-agency-theme/assets/js/main.js",
    "/wp-content/themes/travel-agency-theme/assets/js/tour-detail.js",
    "/wp-content/themes/travel-agency-theme/assets/css/login.css",
]

OBSERVER_JS = r"""
(function () {
  window.__tapPerf = { lcp: 0, cls: 0, longTasks: 0, longTaskMs: 0, lcpEl: '' };
  try {
    new PerformanceObserver(function (list) {
      var e = list.getEntries();
      var last = e[e.length - 1];
      if (last) {
        window.__tapPerf.lcp = last.startTime;
        window.__tapPerf.lcpEl = last.element ? (last.element.tagName + (last.element.id ? '#' + last.element.id : '') + (last.element.className && typeof last.element.className === 'string' ? '.' + last.element.className.split(' ')[0] : '')) : '';
      }
    }).observe({ type: 'largest-contentful-paint', buffered: true });
  } catch (e) {}
  try {
    new PerformanceObserver(function (list) {
      list.getEntries().forEach(function (entry) {
        if (!entry.hadRecentInput) window.__tapPerf.cls += entry.value;
      });
    }).observe({ type: 'layout-shift', buffered: true });
  } catch (e) {}
  try {
    new PerformanceObserver(function (list) {
      list.getEntries().forEach(function (entry) {
        window.__tapPerf.longTasks++;
        window.__tapPerf.longTaskMs += entry.duration;
      });
    }).observe({ type: 'longtask', buffered: true });
  } catch (e) {}
})();
"""

COLLECT_JS = r"""
(function () {
  var nav = performance.getEntriesByType('navigation')[0] || {};
  var paints = {};
  performance.getEntriesByType('paint').forEach(function (p) { paints[p.name] = p.startTime; });
  var res = performance.getEntriesByType('resource');
  var byType = {};
  var totalTransfer = 0;
  var totalDecoded = 0;
  res.forEach(function (r) {
    var t = r.initiatorType || 'other';
    if (!byType[t]) byType[t] = { count: 0, transfer: 0, decoded: 0 };
    byType[t].count++;
    byType[t].transfer += r.transferSize || 0;
    byType[t].decoded += r.decodedBodySize || 0;
    totalTransfer += r.transferSize || 0;
    totalDecoded += r.decodedBodySize || 0;
  });
  var top = res.slice().sort(function (a, b) { return (b.transferSize || 0) - (a.transferSize || 0); }).slice(0, 6).map(function (r) {
    return { name: r.name.split('/').pop().split('?')[0], transfer: r.transferSize || 0, decoded: r.decodedBodySize || 0, type: r.initiatorType };
  });
  var tp = window.__tapPerf || {};
  return {
    status: nav.responseStatus || 0,
    ttfb: nav.responseStart || 0,
    dcl: nav.domContentLoadedEventEnd || 0,
    load: nav.loadEventEnd || 0,
    responseEnd: nav.responseEnd || 0,
    docTransfer: nav.transferSize || 0,
    docDecoded: nav.decodedBodySize || 0,
    fcp: paints['first-contentful-paint'] || 0,
    lcp: tp.lcp || 0,
    lcpEl: tp.lcpEl || '',
    cls: tp.cls || 0,
    longTasks: tp.longTasks || 0,
    longTaskMs: tp.longTaskMs || 0,
    requests: res.length + 1,
    totalTransfer: totalTransfer + (nav.transferSize || 0),
    totalDecoded: totalDecoded + (nav.decodedBodySize || 0),
    byType: byType,
    top: top,
    domNodes: document.getElementsByTagName('*').length,
    title: document.title
  };
})();
"""


class WS:
    def __init__(self, url):
        hostport, path = url[5:].split('/', 1)
        host, port = hostport.split(':')
        self.sock = socket.create_connection((host, int(port)), timeout=90)
        key = base64.b64encode(os.urandom(16)).decode()
        req = (f'GET /{path} HTTP/1.1\r\nHost: {host}:{port}\r\n'
               'Upgrade: websocket\r\nConnection: Upgrade\r\n'
               f'Sec-WebSocket-Key: {key}\r\nSec-WebSocket-Version: 13\r\n\r\n')
        self.sock.sendall(req.encode())
        buf = b''
        while b'\r\n\r\n' not in buf:
            buf += self.sock.recv(4096)
        self.buf = b''

    def _recv_exact(self, n):
        while len(self.buf) < n:
            chunk = self.sock.recv(65536)
            if not chunk:
                raise ConnectionError('closed')
            self.buf += chunk
        out, self.buf = self.buf[:n], self.buf[n:]
        return out

    def send(self, text):
        payload = text.encode()
        header = bytearray([0x81])
        n = len(payload)
        if n < 126:
            header.append(0x80 | n)
        elif n < 65536:
            header.append(0x80 | 126)
            header += struct.pack('>H', n)
        else:
            header.append(0x80 | 127)
            header += struct.pack('>Q', n)
        mask = os.urandom(4)
        header += mask
        self.sock.sendall(bytes(header) + bytes(b ^ mask[i % 4] for i, b in enumerate(payload)))

    def recv(self):
        parts = []
        while True:
            b1, b2 = self._recv_exact(2)
            fin, opcode, masked, n = b1 & 0x80, b1 & 0x0F, b2 & 0x80, b2 & 0x7F
            if n == 126:
                n = struct.unpack('>H', self._recv_exact(2))[0]
            elif n == 127:
                n = struct.unpack('>Q', self._recv_exact(8))[0]
            mask = self._recv_exact(4) if masked else None
            data = self._recv_exact(n)
            if mask:
                data = bytes(b ^ mask[i % 4] for i, b in enumerate(data))
            if opcode == 9:
                self.sock.sendall(bytes([0x8A, 0x80]) + os.urandom(4))
                continue
            if opcode == 8:
                raise ConnectionError('closed')
            parts.append(data)
            if fin:
                return b''.join(parts).decode()


class Browser:
    def __init__(self, width=1440, height=1000, mobile=False, cpu_throttle=1, chrome='google-chrome'):
        self.port = self._free_port()
        self.mobile = mobile
        self.cpu_throttle = cpu_throttle
        self.width = 390 if mobile else width
        self.height = 844 if mobile else height
        args = [
            chrome, '--headless=new', '--disable-gpu', '--no-first-run',
            '--disable-background-networking', '--disable-default-apps',
            '--disable-sync', '--metrics-recording-only', '--mute-audio',
            f'--remote-debugging-port={self.port}',
            f'--window-size={width},{height}',
            '--user-data-dir=' + tempfile.mkdtemp(prefix='tap-perf-chrome-'),
            'about:blank',
        ]
        env = {k: v for k, v in os.environ.items() if k != 'LD_LIBRARY_PATH'}
        self.proc = subprocess.Popen(args, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, env=env)
        target = None
        for _ in range(160):
            try:
                with urllib.request.urlopen(f'http://127.0.0.1:{self.port}/json', timeout=1) as r:
                    pages = [t for t in json.load(r) if t.get('type') == 'page']
                if pages:
                    target = pages[0]
                    break
            except Exception:
                time.sleep(0.25)
        if not target:
            raise RuntimeError('Chrome did not expose a page target')
        self.ws = WS(target['webSocketDebuggerUrl'])
        self.next_id = 0
        self.events = []
        self.call('Page.enable')
        self.call('Runtime.enable')
        self.call('Log.enable')
        self.call('Network.enable')
        self.call('Performance.enable')
        if mobile:
            self.call('Emulation.setDeviceMetricsOverride', {
                'width': 390, 'height': 844, 'deviceScaleFactor': 2, 'mobile': True,
            })
            self.call('Emulation.setTouchEmulationEnabled', {'enabled': True})
        if cpu_throttle and cpu_throttle > 1:
            self.call('Emulation.setCPUThrottlingRate', {'rate': cpu_throttle})
        self.call('Page.addScriptToEvaluateOnNewDocument', {'source': OBSERVER_JS})

    @staticmethod
    def _free_port():
        with socket.socket() as probe:
            probe.bind(('127.0.0.1', 0))
            return probe.getsockname()[1]

    def call(self, method, params=None):
        self.next_id += 1
        req_id = self.next_id
        self.ws.send(json.dumps({'id': req_id, 'method': method, 'params': params or {}}))
        while True:
            msg = json.loads(self.ws.recv())
            if msg.get('id') == req_id:
                return msg
            self.events.append(msg)

    def set_cookies(self, cookies):
        for c in cookies:
            self.call('Network.setCookie', {
                'name': c['name'], 'value': c['value'], 'url': c['url'],
                'path': c.get('path', '/'), 'httpOnly': bool(c.get('httponly', False)),
            })

    def navigate(self, url, timeout=40):
        self.events = []
        self.call('Network.setCacheDisabled', {'cacheDisabled': True})
        self.call('Page.navigate', {'url': url})
        deadline = time.time() + timeout
        while time.time() < deadline:
            msg = json.loads(self.ws.recv())
            self.events.append(msg)
            if msg.get('method') == 'Page.loadEventFired':
                break

    def collect(self, url, settle=1.2, timeout=40):
        start = time.time()
        self.navigate(url, timeout=timeout)
        nav_done = time.time()
        time.sleep(settle)
        res = self.call('Runtime.evaluate', {
            'expression': COLLECT_JS, 'returnByValue': True, 'awaitPromise': True,
        })
        value = res.get('result', {}).get('result', {}).get('value', {})
        metrics = self.call('Performance.getMetrics')
        for m in metrics.get('result', {}).get('metrics', []):
            if m['name'] in ('JSHeapUsedSize', 'LayoutCount', 'RecalcStyleCount', 'ScriptDuration', 'TaskDuration', 'Nodes'):
                value['vm_' + m['name']] = m['value']
        errors = []
        for e in self.events:
            if e.get('method') == 'Runtime.exceptionThrown':
                d = e['params']['exceptionDetails']
                errors.append('EXCEPTION: ' + (d.get('exception', {}).get('description') or d.get('text', ''))[:300])
            elif e.get('method') == 'Runtime.consoleAPICalled' and e['params'].get('type') in ('error',):
                errors.append('CONSOLE error: ' + ' '.join(str(a.get('value', a.get('description', ''))) for a in e['params'].get('args', []))[:300])
            elif e.get('method') == 'Log.entryAdded' and e['params']['entry'].get('level') == 'error':
                errors.append('LOG error: ' + e['params']['entry'].get('text', '')[:300])
        value['errors'] = errors
        value['wall'] = nav_done - start
        return value

    def close(self):
        try:
            self.proc.kill()
            self.proc.wait(timeout=5)
        except Exception:
            pass


def _median(runs, key):
    vals = [r.get(key, 0) or 0 for r in runs]
    return statistics.median(vals) if vals else 0


def summarize(runs):
    out = {
        'status': runs[0].get('status', 0),
        'ttfb_ms': _median(runs, 'ttfb'),
        'ttfb_min_ms': min((r.get('ttfb', 0) or 0) for r in runs),
        'ttfb_max_ms': max((r.get('ttfb', 0) or 0) for r in runs),
        'fcp_ms': _median(runs, 'fcp'),
        'lcp_ms': _median(runs, 'lcp'),
        'lcp_min_ms': min((r.get('lcp', 0) or 0) for r in runs),
        'lcp_max_ms': max((r.get('lcp', 0) or 0) for r in runs),
        'cls': _median(runs, 'cls'),
        'dcl_ms': _median(runs, 'dcl'),
        'load_ms': _median(runs, 'load'),
        'long_tasks': _median(runs, 'longTasks'),
        'long_task_ms': _median(runs, 'longTaskMs'),
        'requests': _median(runs, 'requests'),
        'transfer_kb': _median(runs, 'totalTransfer') / 1024.0,
        'decoded_kb': _median(runs, 'totalDecoded') / 1024.0,
        'doc_transfer_kb': _median(runs, 'docTransfer') / 1024.0,
        'doc_decoded_kb': _median(runs, 'docDecoded') / 1024.0,
        'dom_nodes': _median(runs, 'domNodes'),
        'js_heap_kb': _median(runs, 'vm_JSHeapUsedSize') / 1024.0,
        'layout_count': _median(runs, 'vm_LayoutCount'),
        'recalc_style_count': _median(runs, 'vm_RecalcStyleCount'),
        'script_ms': _median(runs, 'vm_ScriptDuration') * 1000.0,
        'task_ms': _median(runs, 'vm_TaskDuration') * 1000.0,
        'errors': sorted({e for r in runs for e in r.get('errors', [])}),
        'lcp_el': runs[0].get('lcpEl', ''),
        'title': runs[0].get('title', ''),
    }
    sorted_runs = sorted(runs, key=lambda r: r.get('totalTransfer', 0))
    mid = sorted_runs[len(sorted_runs) // 2] if sorted_runs else {}
    out['by_type'] = mid.get('byType', {})
    out['top_resources'] = mid.get('top', [])
    return out


def filter_pages(pages, only):
    if not only:
        return pages
    wanted = [x.strip().lower() for x in only.split(',') if x.strip()]
    return [p for p in pages if any(w in p[0].lower() or w in p[1].lower() for w in wanted)]


def run_browser(args):
    pages = list(PUBLIC_PAGES)
    if args.admin:
        pages += ADMIN_PAGES
    pages = filter_pages(pages, args.only)
    browser = Browser(mobile=args.mobile, cpu_throttle=args.cpu_throttle, chrome=args.chrome)
    results = {}
    errors_total = 0
    try:
        if args.cookie_file:
            with open(args.cookie_file) as fh:
                browser.set_cookies(json.load(fh))
        if args.login_url:
            browser.navigate(args.login_url, timeout=40)
            time.sleep(1.0)
        for name, path in pages:
            url = args.base_url.rstrip('/') + path
            runs = []
            for _ in range(args.runs):
                runs.append(browser.collect(url, settle=args.settle))
                time.sleep(0.15)
            s = summarize(runs)
            s['url'] = url
            s['runs'] = [{
                'status': r.get('status'), 'ttfb': r.get('ttfb'), 'fcp': r.get('fcp'),
                'lcp': r.get('lcp'), 'cls': r.get('cls'), 'load': r.get('load'),
                'dcl': r.get('dcl'), 'requests': r.get('requests'),
                'transfer': r.get('totalTransfer'), 'decoded': r.get('totalDecoded'),
                'docTransfer': r.get('docTransfer'), 'docDecoded': r.get('docDecoded'),
                'domNodes': r.get('domNodes'), 'jsHeap': r.get('vm_JSHeapUsedSize'),
                'layoutCount': r.get('vm_LayoutCount'), 'recalcStyleCount': r.get('vm_RecalcStyleCount'),
                'scriptDuration': r.get('vm_ScriptDuration'), 'taskDuration': r.get('vm_TaskDuration'),
                'longTasks': r.get('longTasks'), 'longTaskMs': r.get('longTaskMs'),
                'errors': r.get('errors', []),
            } for r in runs]
            results[name] = s
            errors_total += len(s['errors'])
            print(f"{name:32s} HTTP {s['status']:3d} | TTFB {s['ttfb_ms']:6.0f} ms | FCP {s['fcp_ms']:6.0f} | LCP {s['lcp_ms']:6.0f} | CLS {s['cls']:.3f} | Load {s['load_ms']:6.0f} | req {s['requests']:3.0f} | {s['transfer_kb']:6.1f} KB ({s['decoded_kb']:6.1f} KB raw) | DOM {s['dom_nodes']:5.0f} | JS {s['script_ms']:5.0f} ms | errors {len(s['errors'])}", flush=True)
            for e in s['errors']:
                print('   ERROR:', e, flush=True)
    finally:
        browser.close()
    payload = {
        'mode': 'browser',
        'base_url': args.base_url,
        'runs': args.runs,
        'mobile': args.mobile,
        'cpu_throttle': args.cpu_throttle,
        'generated_at': time.strftime('%Y-%m-%d %H:%M:%S'),
        'pages': results,
    }
    if args.json:
        with open(args.json, 'w') as fh:
            json.dump(payload, fh, indent=2, ensure_ascii=False)
        print('JSON written to', args.json)
    return 0 if errors_total == 0 else 1


def _http_fetch(base_url, path, accept_gzip=True):
    parsed = urllib.parse.urlparse(base_url)
    host = parsed.hostname
    port = parsed.port or (443 if parsed.scheme == 'https' else 80)
    conn_cls = http.client.HTTPSConnection if parsed.scheme == 'https' else http.client.HTTPConnection
    conn = conn_cls(host, port, timeout=30)
    t0 = time.perf_counter()
    headers = {'Accept-Encoding': 'gzip'} if accept_gzip else {}
    conn.request('GET', path, headers=headers)
    resp = conn.getresponse()
    first_byte = time.perf_counter()
    body = resp.read()
    end = time.perf_counter()
    conn.close()
    return {
        'status': resp.status,
        'ttfb_ms': (first_byte - t0) * 1000,
        'total_ms': (end - t0) * 1000,
        'bytes': len(body),
        'encoding': resp.getheader('Content-Encoding') or '',
        'type': resp.getheader('Content-Type') or '',
        'cache': resp.getheader('Cache-Control') or '',
    }


def run_http(args):
    pages = list(PUBLIC_PAGES)
    if args.admin:
        pages += ADMIN_PAGES
    pages = filter_pages(pages, args.only)
    results = {}
    print(f"{'Página':30s} {'HTTP':>4s} {'TTFB med':>9s} {'TTFB min':>9s} {'TTFB max':>9s} {'Total med':>10s} {'KB':>8s} {'Gzip':>5s}")
    for name, path in pages:
        for _ in range(args.warmup):
            _http_fetch(args.base_url, path)
        runs = [_http_fetch(args.base_url, path) for _ in range(args.runs)]
        ttfb = [r['ttfb_ms'] for r in runs]
        tot = [r['total_ms'] for r in runs]
        row = {
            'status': runs[0]['status'],
            'ttfb_median_ms': statistics.median(ttfb),
            'ttfb_min_ms': min(ttfb),
            'ttfb_max_ms': max(ttfb),
            'total_median_ms': statistics.median(tot),
            'kb_median': statistics.median([r['bytes'] for r in runs]) / 1024.0,
            'encoding': runs[0]['encoding'],
            'url': args.base_url.rstrip('/') + path,
        }
        results[name] = row
        print(f"{name:30s} {row['status']:4d} {row['ttfb_median_ms']:8.1f}ms {row['ttfb_min_ms']:8.1f}ms {row['ttfb_max_ms']:8.1f}ms {row['total_median_ms']:9.1f}ms {row['kb_median']:7.1f} {row['encoding'] or '-':>5s}")
    assets = []
    if args.assets:
        print("\nAssets (gzip header check):")
        for path in ASSET_PATHS:
            r = _http_fetch(args.base_url, path)
            assets.append({'path': path, **r})
            print(f"  {r['status']} {r['ttfb_ms']:6.1f}ms {r['bytes']/1024:8.1f}KB enc={r['encoding'] or '-':6s} type={r['type']:28s} {path}")
    payload = {
        'mode': 'http',
        'base_url': args.base_url,
        'runs': args.runs,
        'generated_at': time.strftime('%Y-%m-%d %H:%M:%S'),
        'pages': results,
        'assets': assets,
    }
    if args.json:
        with open(args.json, 'w') as fh:
            json.dump(payload, fh, indent=2, ensure_ascii=False)
        print('JSON written to', args.json)
    return 0


def main():
    ap = argparse.ArgumentParser(description='Performance benchmark for the Travel Agency site')
    ap.add_argument('--base-url', default='http://localhost:10009')
    ap.add_argument('--runs', type=int, default=5)
    ap.add_argument('--warmup', type=int, default=1)
    ap.add_argument('--settle', type=float, default=1.2, help='extra seconds after load to settle LCP/CLS (browser mode)')
    ap.add_argument('--mobile', action='store_true')
    ap.add_argument('--cpu-throttle', type=float, default=1)
    ap.add_argument('--json', default='')
    ap.add_argument('--only', default='', help='comma separated name/path substrings to filter pages')
    ap.add_argument('--cookie-file', default='', help='JSON array of CDP cookies ({name,value,url})')
    ap.add_argument('--login-url', default='', help='URL visited first in the same browser session to authenticate')
    ap.add_argument('--admin', action='store_true', help='include wp-admin pages')
    ap.add_argument('--http', action='store_true', help='use raw HTTP timings instead of headless Chrome')
    ap.add_argument('--assets', action='store_true', help='with --http: also check compression of key CSS/JS assets')
    ap.add_argument('--chrome', default=os.environ.get('CHROME_BIN', 'google-chrome'))
    args = ap.parse_args()
    if args.http:
        return run_http(args)
    return run_browser(args)


if __name__ == '__main__':
    sys.exit(main())
