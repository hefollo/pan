# Google AdSense 配置

程序 1647 起，在后台「广告公告位设置 → Google AdSense」管理账号和广告位，无需编辑模板。未保存配置时预填发布商 `ca-pub-6112564004010114` 和 A 广告位 `6094417742`，广告总开关默认关闭。站长可以替换为自己的账号并保存；已有配置优先，主动清空并保存后不会自动填回默认值。

## 发布前检查

1. 在「网站信息设置」填写接收举报、版权投诉和隐私请求的公开联系方式。填写邮箱时，举报页可以打开邮件应用。未填写时会引导访问者查看首页公告，请确认公告里确有可用的渠道。站点不会自动发送举报。
2. 从页脚打开隐私政策、关于与条款、举报与联系。核对实际启用的存储、内容检测、广告供应商和数据处理方式，按本站实际情况修订 `includes/templates/help/` 下的说明。已自定义菜单的站点可以在布局编辑器中添加内置的「帮助中心」。
3. 分别用中文和英文浏览器访问首页与三篇教程，确认能看到正文。检查服务器或防火墙没有拦截公开页面，也不要为抓取工具提供另一套内容。文件密码和私密权限照常生效。
4. 检查 `ads.txt` 中的发布商与后台一致。若使用自定义页脚或外部脚本管理广告，还应检查这些位置，避免额外投放。
5. 可选的 XML 站点地图位于网站根目录的 `sitemap.php`。它只列出首页、教程、隐私政策和条款。可将完整网址提交至 Search Console，或将下列示例的域名替换为本站实际地址，加入域名根目录的 `robots.txt`，保留已有规则。

```text
Sitemap: https://example.org/sitemap.php
```

Folio 支持在文件列表和帮助栏目之间动态切换。启用 AdSense 后，如果目标页面需要加载或卸载 Google 自动广告脚本，浏览器会完整打开该页面。这样返回网盘或进入隐私、举报页面时，教程里的广告脚本就会随原页面退出。

## 网盘后台

| 设置 | 填写内容 |
|---|---|
| 广告总开关 | 开启后仅在上传与管理、图片外链和文件夹分享三篇教程加载 Google 广告脚本 |
| 发布商 ID | 广告代码里 `data-ad-client` 的值，格式是 `ca-pub-` 加 16 位数字 |
| A 区教程横幅 | 控制教程正文末尾的独立手动广告位 |
| A 区广告位 ID | 广告代码里 `data-ad-slot` 的数字；从 AdSense「广告 → 按广告单元 → 展示广告」取得 |
| C 区锚定位置 | 「仅底部」限制锚定广告只在屏幕底部；也可选择「跟随 AdSense 设置」 |

填写 ID 即可，不要粘贴 `<script>`、`<ins>` 或整个 HTML 片段。点击本页「保存设置」后，前台完整刷新一次读取新配置。更换账号时，发布商 ID 和 A 广告位应当属于同一账号。

关闭广告但保留有效发布商 ID 时，普通页面仍输出网站所有权验证元标记；清空发布商 ID 后不再输出。登录、注册、找回密码页面始终不输出广告或验证标记。后台布局预览不加载真实广告。

站内图文广告由「广告公告位设置」单独管理。上传、编辑、购买、账号设置、隐私、条款、举报和错误页只保留公告。文件详情和已解锁的文件夹分享支持按编号举报，布局编辑器可修改入口文字。

## A、B、C 的区别

- **A 区教程横幅**使用后台填写的广告位 ID，放在教程正文之后。文件列表、个人空间、上传、下载、文件详情、赞助与购买、登录、隐私、条款、举报和错误页都不加载内置 Google 广告脚本。
- **B：Google 自动页内广告。** 在 AdSense 的网站广告设置中开启「页内广告」。具体位置、数量和填充由 Google 决定，程序没有把 B 固定插进某一条文件记录。
- **C：Google 原生锚定广告。** 在 AdSense 中开启「锚定广告」；网盘选择「仅底部」时，使用官方支持的 `data-overlays="bottom"` 参数限制到屏幕底部。它不会关闭页内广告、侧轨或全屏广告，也不是用手动广告单元制作的固定悬浮框。

需要 **A+B+C**：在网盘启用总开关与 A，填写账号/广告位，C 选「仅底部」；在 AdSense 保留「页内广告」和「锚定广告」。如果不要侧轨和全屏广告，请在 AdSense 中关闭对应格式。

只需要 **A+C**：保持上述网盘配置，在 AdSense 关闭自动「页内广告」。手动 A 广告不受这个自动格式开关影响。

## 验证和排查

1. 将修改后的源码部署到线上并在后台保存账号。打开普通首页，查看网页源代码，搜索 `google-adsense-account`，确认是自己的发布商 ID。
2. 在 AdSense 的网站所有权验证中选「元标记」，完成验证、申请审核。只有公开可访问的线上网站才能供 Google 验证，本机隔离测试不代表线上审核通过。
3. 站点审核通过、Google 成功投放后才会看到真实广告。未填充的 A 广告会自动收起；关闭广告、已保存的 ID 为空或教程没有广告位容器时，不生成 A 占位框。
4. 在 AdSense 查看收益与广告展示报告。网盘后台仅管理接入配置，不提供 Google 收益数据。

可参考 [抓取工具排查](https://support.google.com/adsense/answer/2381908?hl=zh-Hans)、[管理用户上传内容](https://support.google.com/adsense/answer/3011869?hl=zh-Hans)、[隐私政策必要内容](https://support.google.com/adsense/answer/1348695?hl=zh-Hans)、[提交站点地图](https://developers.google.com/search/docs/crawling-indexing/sitemaps/build-sitemap?hl=zh-cn)、[连接网站](https://support.google.com/adsense/answer/7584263)、[自动广告设置](https://support.google.com/adsense/answer/9305577)、[仅底部锚定代码参数](https://support.google.com/adsense/answer/7478225)。

## 本地回归验证

浏览器测试需要 Chrome 和 Python 包 `websocket-client`。以下离线检查无需业务数据库，使用模拟广告请求。

```bash
php tools/regression/public_access.php
php tools/regression/public_links.php
php tools/regression/help_pages.php
php tools/regression/adsense.php
python tools/regression/adsense_browser.py --chrome "Chrome可执行文件绝对路径" --width 1440
python tools/regression/adsense_browser.py --chrome "Chrome可执行文件绝对路径" --width 375
```

浏览器回归使用 Python 的 `websocket-client` 包、本机 Chrome/Edge 和临时本地服务；广告队列是模拟对象。正常结束关闭测试浏览器与服务，不使用个人浏览器资料或 Google 账号。
