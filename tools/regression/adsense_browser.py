"""Run the real A-unit script in headless Chrome using a fake Google queue."""
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
import argparse
import base64
import json
import subprocess
import tempfile
import threading
import time
from urllib.request import urlopen
import websocket

ROOT = Path(__file__).resolve().parents[2]
PAGE = r'''<!doctype html><html lang="zh-CN"><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="/assets/css/adsense.css">
<style>
*{box-sizing:border-box}body{margin:0;padding:18px;background:#f5f7fb;color:#202b45;font:14px/1.6 sans-serif}
main{max-width:1000px;margin:auto}.folio-browser{background:white;border:1px solid #e5e9f2;padding:20px;border-radius:10px}
.filelist{padding:10px}.filelist div{padding:18px;border-bottom:1px solid #e5e9f2}
.adsbygoogle[data-ad-status=filled]{background:#edf1ff;min-height:100px}
h1{font-size:22px}#result{white-space:pre-wrap;overflow-wrap:anywhere;font-size:12px}button{font:inherit}
</style><body class="theme-folio"><main><h1>文件列表 · 广告位隔离验证</h1>
<div id="canvas"><div class="folio-browser"><div class="filelist"><div>旅行照片.jpg</div><div>项目说明.pdf</div></div></div></div>
<pre id="result">Running…</pre></main>
<script id="pan-adsense-unit" data-ad-client="ca-pub-1234567890123456" data-ad-slot="1234567890"></script>
<script>window.adRequests=0;window.adsbygoogle={push:function(){window.adRequests++}};</script>
<script src="/assets/js/adsense.js"></script><script>
(async function(){
  let count=0;const labels=[];
  const wait=()=>new Promise(resolve=>setTimeout(resolve,100));
  function check(ok,label){if(!ok)throw new Error(label);count++;labels.push(label)}
  const canvas=document.getElementById('canvas');
  const banners=()=>document.querySelectorAll('[data-pan-adsense-banner]');
  const unit=()=>document.querySelector('[data-pan-adsense-banner] ins');
  function route(path,html){history.replaceState({},'',path);canvas.innerHTML=html;document.dispatchEvent(new CustomEvent('folio:navigated'))}
  const list='<div class="folio-browser"><div class="filelist"><div>旅行照片.jpg</div><div>项目说明.pdf</div></div></div>';
  try{
    await wait();
    check(banners().length===1&&adRequests===1,'Initial list creates exactly one A request');
    check(banners()[0].nextElementSibling.classList.contains('folio-browser'),'A is outside and above file controls');
    check(unit().dataset.adClient==='ca-pub-1234567890123456'&&unit().dataset.adSlot==='1234567890','A uses backend config');
    const first=banners()[0];
    window.PanAdSense.mount();window.PanAdSense.mount();await wait();
    check(banners().length===1&&banners()[0]===first&&adRequests===1,'Repeated mount preserves initialized ad');
    const auto=document.createElement('div');auto.textContent='模拟 Google 页内广告 B';auto.dataset.autoAd='';
    canvas.insertBefore(auto,canvas.querySelector('.folio-browser'));
    window.PanAdSense.mount();await wait();
    check(banners().length===1&&banners()[0]===first&&adRequests===1,'Automatic B insertion does not duplicate or move A');
    unit().setAttribute('data-ad-status','unfilled');await wait();
    check(first.hidden,'Unfilled A collapses the whole region');
    window.PanAdSense.mount();await wait();unit().setAttribute('data-ad-status','filled');await wait();
    check(!first.hidden,'Fill observer remains active after remount');
    canvas.querySelector('.filelist').innerHTML='<div>刷新后的文件</div>';
    window.dispatchEvent(new Event('resize'));await wait();
    check(adRequests===1&&banners()[0]===first,'List refresh and resize do not refresh ads');
    route('/sponsor.php','<div>赞助名单</div>');await wait();
    check(banners().length===0&&adRequests===1,'Non-list pages do not add manual A');
    route('/user.php?tab=files',list);await wait();
    check(banners().length===1&&adRequests===2,'Dynamic navigation mounts A on personal files');
    route('/user.php?tab=account',list);await wait();
    check(banners().length===0&&adRequests===2,'Account settings are excluded');
    route('/index.php','<div id="panPreviewBar">预览</div>'+list);await wait();
    check(banners().length===0&&adRequests===2,'Layout preview requests no manual ads');
    document.body.classList.add('folio-share');route('/index.php',list);await wait();
    check(banners().length===0&&adRequests===2,'File share view is excluded');
    document.body.classList.remove('folio-share');
    route('/index.php','<div id="pane" style="display:none">'+list+'</div>');await wait();
    check(banners().length===0&&adRequests===2,'Hidden containers do not request ads');
    document.getElementById('pane').style.display='block';await wait();await wait();
    check(banners().length===1&&adRequests===3,'Hidden container becoming visible mounts without resize');
    route('/index.php','<div id="pane" style="width:0">'+list+'</div>');await wait();
    window.PanAdSense.mount();await wait();
    check(adRequests===3,'Zero-width containers wait through repeated mounts');
    document.getElementById('pane').style.width='100%';await wait();await wait();
    check(banners().length===1&&adRequests===4,'Container width restoration requests exactly once');
    window.adsbygoogle={push:function(){throw new Error('Simulated blocked loader')}};
    route('/index.php',list);await wait();
    check(banners().length===1&&banners()[0].hidden,'Queue errors do not break files or leave empty box');
    window.adsbygoogle={push:function(){window.adRequests++}};
    route('/index.php','<div class="table-responsive"><div class="filelist"><div>兼容其他主题</div></div></div>');await wait();
    check(banners().length===1&&adRequests===5&&banners()[0].nextElementSibling.classList.contains('table-responsive'),'Legacy file container receives A outside the table');
    route('/index.php',list);await wait();unit().setAttribute('data-ad-status','filled');await wait();
    check(document.documentElement.scrollWidth<=innerWidth,'Layout has no horizontal overflow');
    document.getElementById('result').textContent='PASS: '+count+' browser checks\n'+labels.join('\n');
    document.body.dataset.tests='passed';document.body.dataset.count=count;
  }catch(error){document.body.dataset.tests='failed';document.getElementById('result').textContent='FAIL: '+error.stack}
})();
</script></body></html>'''


class Handler(BaseHTTPRequestHandler):
    def do_GET(self):
        path = self.path.split('?', 1)[0]
        if path in ('/assets/css/adsense.css', '/assets/js/adsense.js'):
            content = (ROOT / path.lstrip('/')).read_bytes()
            kind = 'text/css' if path.endswith('.css') else 'application/javascript'
        elif path in ('/', '/index.php', '/user.php', '/sponsor.php'):
            content, kind = PAGE.encode('utf-8'), 'text/html'
        else:
            self.send_error(404)
            return
        self.send_response(200)
        self.send_header('Content-Type', kind + '; charset=utf-8')
        self.send_header('Content-Length', str(len(content)))
        self.end_headers()
        self.wfile.write(content)

    def log_message(self, *args):
        pass


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--chrome', default=r'C:\Program Files\Google\Chrome\Application\chrome.exe')
    parser.add_argument('--width', type=int, default=1440)
    parser.add_argument('--screenshot', type=Path)
    args = parser.parse_args()
    server = ThreadingHTTPServer(('127.0.0.1', 0), Handler)
    threading.Thread(target=server.serve_forever, daemon=True).start()
    try:
        # Windows browser launchers can detach: wait for CDP, rather than launcher stdout.
        with tempfile.TemporaryDirectory(prefix='pan-adsense-regression-', ignore_cleanup_errors=True) as profile:
            command = [args.chrome, '--headless=new', '--disable-gpu', '--hide-scrollbars', '--no-first-run', '--no-default-browser-check', '--disable-background-timer-throttling', '--remote-debugging-port=0', f'--user-data-dir={profile}', f'--window-size={args.width},1200', f'http://127.0.0.1:{server.server_port}/index.php']
            process = subprocess.Popen(command, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
            connection = None
            try:
                active_port = Path(profile) / 'DevToolsActivePort'
                deadline = time.monotonic() + 20
                while not active_port.exists():
                    if time.monotonic() > deadline:
                        raise RuntimeError('Headless browser did not expose its local test port')
                    time.sleep(.1)
                port = active_port.read_text().splitlines()[0]
                with urlopen(f'http://127.0.0.1:{port}/json/list', timeout=5) as response:
                    targets = json.load(response)
                target = next(item for item in targets if item['type'] == 'page')
                connection = websocket.create_connection(target['webSocketDebuggerUrl'], suppress_origin=True, timeout=5)
                serial = 0

                def cdp(method, params=None):
                    nonlocal serial
                    serial += 1
                    connection.send(json.dumps({'id': serial, 'method': method, 'params': params or {}}))
                    while True:
                        reply = json.loads(connection.recv())
                        if reply.get('id') == serial:
                            if 'error' in reply:
                                raise RuntimeError(reply['error'])
                            return reply.get('result', {})

                cdp('Emulation.setDeviceMetricsOverride', {'width':args.width, 'height':1200, 'deviceScaleFactor':1, 'mobile':False})
                while True:
                    state = cdp('Runtime.evaluate', {'expression':'({state:document.body.dataset.tests,text:document.getElementById("result").textContent,count:document.body.dataset.count})', 'returnByValue':True})['result'].get('value', {})
                    if state.get('state') == 'failed':
                        raise RuntimeError(state['text'])
                    if state.get('state') == 'passed':
                        break
                    if time.monotonic() > deadline:
                        raise RuntimeError('Browser test timeout: ' + str(state))
                    time.sleep(.1)
                if args.screenshot:
                    args.screenshot.parent.mkdir(parents=True, exist_ok=True)
                    shot = cdp('Page.captureScreenshot', {'captureBeyondViewport':True})
                    args.screenshot.write_bytes(base64.b64decode(shot['data']))
                print(f'PASS: {state["count"]} browser checks at {args.width}px, real adsense.js, fake Google queue, no real ad requests')
            finally:
                if connection:
                    try:
                        cdp('Browser.close')
                    except Exception:
                        pass
                    connection.close()
                try:
                    process.wait(timeout=5)
                except subprocess.TimeoutExpired:
                    process.terminate()
                time.sleep(.5)
    finally:
        server.shutdown()
        server.server_close()


if __name__ == '__main__':
    main()
