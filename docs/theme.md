# 主题开发文档

这份文档写给想给网盘换外观的站长：怎么写一个主题包、怎么在后台摆页面上的卡片。

不需要会 PHP。主题包里只有 **theme.json、Mustache 模板、布局 JSON、样式表、脚本、图片和字体**，程序不接受任何能在服务器上执行的文件。

> 最快的上手方式：在后台「外观设置 → 主题包」里把一个现有外观**导出**，改样式表，打成 zip 再**上传**。下面第 1 节就是这条路。示例主题在 [`docs/theme-example/sample-note/`](theme-example/sample-note/)。

---

### 内置网盘工作区示例：Folio

`themes/folio/` 展示了主题如何改变信息架构和交互：默认布局组合功能卡片、主题模板重排外壳与上传区、`workspace.js` 在原文件行 DOM 上提供网格/列表、更多操作和详情侧栏。它保留 `.uc-filelist`、`.fd-row`、`data-uc` 和原始动作按钮，监听 `pan:listrefresh` 并观察表格 tbody 替换，使局部刷新后继续生效。数据和写入权限仍由系统卡片、目录及上传接口负责。主题不包含 PHP，也不修改已有站点设置。

Folio 2.30.1 的更多菜单仍保留原 `details`、按钮和行上下文，`workspace.js` 在打开时按文件主区与视口定位原菜单，不把动作节点移到 body；长括号说明分为主标签和说明文字。页面滚动或尺寸变化时收起，Esc 恢复 summary 焦点；相关窗口监听由 `FolioPageLife` 统一释放。

Folio 2.31 在手机列表视图中将原动作移入同行的 `details` 菜单，网格视图或 768px 以上恢复原快捷操作；不复制操作按钮或改变事件上下文。原表格行继续负责选择与局部刷新，手机元信息只作显示，原列保留给桌面和详情读取。搜索结果目录链接单独显示，密码用图标角标提示。上传页隐藏重复顶部上传入口，原文件/文件夹选择保持。

Folio 2.32 的详情预览读取行上的 `data-preview` / `data-preview-kind`。公共、个人与游客系统卡片通过 `file_list_preview_data()` 复用原公共列表规则，仅提供未加密码、正常状态且允许预览的类型；文本默认不超过256KiB。主题按选中状态加载图片、音视频或最多4000字符的纯文本，沿用 `view.php` / `text.php` 的校验与 `preview=1` 计数规则。关闭、刷新与 `FolioPageLife` 清理会释放资源；序号和中止请求防止旧响应覆盖新文件。

Folio 2.32.1 在桌面（1280px起）为原详情栏使用 `position:sticky`。`workspace.js` 按导航和公告实际高度设置避让距离，并按视口与文件区域剩余空间限制栏高；滚动通过一帧一次的几何更新完成，不重新渲染预览。详情栏仅隐藏自身滚动条，保留原生滚动与内部文本预览的滚动能力。公告尺寸由 `ResizeObserver` 监听；切页清理监听器、待执行帧、观察器与变量，移动端继续使用原固定抽屉。

Folio 2.32.2 的详情卡片在桌面采用600px统一高度，按视口和文件区域的可用空间设置上限；各种预览统一190px、名字区72px。`.folio-details-body` 承载内部滚动，原操作区保留在底部，文件类型或名字长度不改变外框及按钮位置。名字通过原生 `details/summary` 展开，完整文本在固定名字区内滚动；旧发布模板由脚本包装同一节点和内容区。切换文件重置滚动，离页移除标题监听。默认模板取消装饰性权限说明，旧 `.folio-inspector-foot` 也隐藏；权限判断保持。高度不足的短屏保留原生滚动访问全部内容。

Folio 2.1 的后台沿用前台的深色主导航和浅色分组侧栏；请保留 `.navbar-nav` 及原页面链接，使动态换页和表单初始化继续工作。上传模板使用原上传器的 `isPreparing`、`foldersEnabled`、`clickFolder` 与 `selectFile`，目录能力由服务端给出，不能仅凭按钮决定权限。后台 `admin.panel` 的 `panel` 字段是内部查找键，不应加入内联编辑定位符，否则预览时无法取到面板。详见 [界面审查记录](interface-audit.md)。

Folio 2.3 提供独立的 `admin/file`、`admin/folders`、`admin/replace` 布局及后台增强脚本。它们复用原面板、表格实例、操作和导航链接，不在 PHP 控制器中加入主题分支。新默认布局仍不会覆盖站长保存的发布布局。

Folio 2.4 继续覆盖 `admin/user`、`admin/order`、`admin/mail_log`。用户表的两列 `openid` 有不同用途，展示增强应按真实列位置区分；发信页会用原 AJAX 替换统计、筛选、记录和分页四个容器，增强需在替换后重新应用并保持幂等。订单的关键词过滤仅针对当前页，不能标为全站查询，也不能绕开原支付和权限处理表单。

Folio 2.23 的 `purchase-workspace.js/css` 配合 `blocks/buy/header` 与 `blocks/buy/plans` 模板提供分类筛选和权益展开。分类取实际 `.buy-group` 标题，主区与侧栏共用状态，隐藏组不影响原 `data-plan`、支付 radio 或登录链接；完整权益仍在 DOM 中。个人与游客我的文件默认收起空详情栏，保留原详情入口与局部刷新。新增三项购买标签使全局主题设置达到60项上限；后续添加设置须检查主题引擎上限。

Folio 2.24 的 `admin-appearance.js/css` 通过现有设置适配器组织外观页。三个页签互斥，主题设置按字段key分组，只移动原节点、不禁用隐藏字段；所有60项仍随原表单提交。`themeSettingsForm` 明确使用POST，使公共悬浮保存栏识别主题保存范围。公共保存模板使用15秒超时和非阻塞反馈，成功自动刷新；`theme_settings_save()` 成功后更新请求内设置缓存，404同步可读取新值。错误不会污染缓存，适用回归为 `php tools/regression/theme_settings.php`。

Folio 2.25 的 `front-navigation.js/css` 用于 index/sponsor/violation 和 user 的 files 页签。主题引擎仅为这些Folio正文生成 `folio-page:start/end` 注释，不增加破坏直接子级CSS的包裹层；页面末尾组件放在 `data-folio-page-scripts` 容器。导航预取必要脚本/样式后，保留外壳/页脚和公共公告广告，只替换注释间内容并重放受控组件。不要把脚本移到无标记的正文中依赖自动执行。

`FolioPageLife.add()` 登记本页持有的释放函数，`guard()` 返回是否允许离页。共享文件脚本只在该对象存在时登记清理，监听器使用自有命名空间；不能清空其它模块的document事件。原PanList保留列表内刷新，并通过owns把跨页历史交给Folio导航。页面HTML不做内存缓存，历史只保存滚动位置；非目标页、认证状态改变、预览和不支持的环境保留完整导航。

Folio 2.26 的 `layouts/file.json`、`blocks/file/*` 与 `file-view.js/css` 提供文件查看工作区。共享 `file.preview`/`file.tabs` 卡片仅补充只读展示字段；原播放器、复制与管理脚本继续使用，Folio播放器模板为资源加载失败提供原生控件降级。文本嵌入现有 `preview.php?preview=1`，保留它的CSP与权限检查；密码表单仍由 `check_file_pwd()` 校验。脚本只移动旧布局的原节点，不写回发布布局。密码未验证时不渲染文件预览、外链或管理内容；非Folio仍走原访问分支。

Folio 2.27 覆盖 `blocks/edit/editor` 与 `blocks/edit/scripts`，使用 `editor.js/css` 提供编辑工作台。原 `#file_content`、`#file_id`、`#csrf_token` 等标记保持；脚本等 DOM 完整后读取页脚配置，再调用原 `saveFileContent`。成功快照取本次发送内容；保存期间新输入继续保持脏状态，失败不清空内容。回包 `hash` 是内容 MD5，不能用它替代查看地址中的分享 token。行号只渲染当前视口；自动换行时隐藏逻辑行号，Tab 保持原生焦点导航。模板在 textarea 开头补一个供 HTML 解析器消费的换行，确保文件本身的首个空行不被吞掉。其它主题继续使用原模板和脚本。

Folio 2.28 引入文件页提示与奖励的非折叠 `section`。`common.reward` 仅增加只读 `is_file_page` 字段；文件页常显，其它页面保留原标记与手机隐藏策略。原后台开关、标题、图片和公告继续有效。

Folio 2.29 将文件查看改为独立内容工作台：自 2.29.2 起桌面保留与文件列表一致的双层导航和本文件快捷入口；预览与文件工具并排，提示/红包移到下方通栏。`file-view.js` 同时兼容旧发布布局，仅移动原节点；手机按预览、常显支持、文件工具排列。2.29.1 起下载/复制分享移入原有固定顶栏，文件标题正常滚动，避免整块标题遮挡预览和页签；页内定位偏移只取顶栏和公告高度；复制分享使用原Clipboard的文本属性以兼容隐藏页签。放大预览使用原生 `dialog`，Esc/关闭后还原原节点、页面滚动与焦点；浏览器不支持时隐藏增强入口。空支持区不占位，不写回站长布局。

Folio 2.30 按新要求将原奖励 `section` 移到文件工具的最后一个“扫码领红包”页签，替代文件页奖励常驻底部展示；提示仍保持展开。只有原后台开关实际输出奖励且页签能力可用时才增强，不复制标题、图片或配置；不支持增强时保留原卡片。页签按实际数量等宽，窄屏使用简短可见文案和完整可访问名称，沿用原 Bootstrap 点击、方向键/Home/End与选中反馈。

## 0. 三个概念

| 概念 | 是什么 | 谁来改 |
|---|---|---|
| **卡片**（block） | 页面上的一块内容：导航栏、文件列表、上传面板、广告位…… 每张卡片有一个模板和若干配置项 | 程序自带的卡片由程序提供；主题可以覆盖它们的模板，也可以自带纯展示卡片 |
| **主题包**（theme） | 一个文件夹：`theme.json` + 样式 + 模板 + 默认布局。可以继承一个已有外观，只改一部分 | 主题作者写，站长在后台上传 |
| **布局**（layout） | 某个页面上放哪些卡片、什么顺序、怎么嵌套、每张卡片的配置 | 主题给默认布局；站长在后台「页面布局」里拖拽修改，按主题、按页面分别保存 |

前台和后台都是这样拼出来的。后台页面里的表单和表格是程序的功能（字段名、按钮 id 脚本要用），主题只能**换皮、调整摆放**，不能改掉它们的结构。

---

## 1. 五分钟做一个主题

1. 后台 → 设置 → **外观设置**，页面下方「主题包」面板里，在「把一个外观导出成 zip，当作写新主题的起点」那一栏选一个你喜欢的外观，点**导出**。得到 `<外观id>-custom.zip`。
2. 解压，目录大概是：
   ```
   cloud-custom/
   ├─ theme.json            主题清单
   ├─ assets/style.css      你的样式（现在是空的）
   ├─ layouts/*.json        这个外观现在各页面的布局
   └─ README.md
   ```
3. 改 `theme.json` 里的 `id`（小写字母开头，字母数字短横线）和 `name`，在 `assets/style.css` 里写样式：
   ```css
   body.theme-cloud-custom .well{ border-radius: 20px; }
   ```
4. 把文件夹打成 zip（zip 里带不带这一层文件夹都行），回到「主题包」面板**上传**。
5. 在上面的外观列表里选中你的主题，**保存**。前台、后台一起换。

要改页面上卡片的排列，去 设置 → **页面布局**。

---

## 2. 主题包的目录

```
my-theme/
├─ theme.json                  必需
├─ assets/                     样式、脚本、图片、字体（目录名随意，theme.json 里引用就行）
│  ├─ style.css
│  └─ admin.css
├─ templates/                  Mustache 模板，覆盖程序的同名模板，或者给主题自带的卡片用
│  └─ blocks/
│     ├─ shell/footer.mustache        覆盖页脚卡片的模板
│     └─ theme/welcome.mustache       主题自带卡片 theme.welcome 的模板
├─ layouts/                    各页面的默认布局
│  ├─ index.json
│  └─ admin/index.json
├─ preview.png                 外观列表里的预览图（可选）
└─ README.md                   说明（可选）
```

上传后装在网站的 `content/themes/<id>/` 下。这个目录不在程序更新范围内，在线更新、覆盖上传更新包都不会动它。

### 包的限制

- 允许的扩展名：`json mustache css js png jpg jpeg gif webp svg ico woff woff2 ttf otf txt md`，**别的一律整包拒绝**（包括 `.php`、`.htaccess`、`.user.ini`）。
- 路径只能用字母、数字、`_ - .`，不能有 `..`、反斜杠、隐藏文件（`.` 开头）、绝对路径。有的打包工具会把路径写成反斜杠，被拒的话换 7-Zip 等工具重新打包。
- SVG 里不能有 `<script>`、`on…=` 事件属性、`javascript:`、`<foreignObject>`、`<iframe>` 等。
- 模板必须在 `templates/` 下，安装前会逐个解析，**有语法错误整包拒绝**并告诉你是哪个文件。
- `theme.json` 里引用的样式、脚本、预览图必须真的在包里；`extends` 的父主题必须存在。
- 大小：zip 不超过 20 MB，解压后不超过 30 MB，单个文件不超过 5 MB，最多 500 个文件。
- 主题 id 不能和内置外观重名。

### 升级、删除、导出

- **升级**：上传同一个 `id` 的新版本就是覆盖升级。站长调过的主题设置、改过的布局都保留。
- **删除**：在「主题包」面板里删。正在使用的主题、被别的主题继承的主题不能删。删除会同时删掉它的设置和布局。
- **导出**：上传的主题导出原包，并把站长在后台**已发布**的布局写进 `layouts/`，拿到别的站上传就是同一个样子。内置外观导出成「继承它的子主题」骨架。

> 主题包里的 JS 在你的网站域名下运行，能做的事和站长自己写在页脚里的代码一样多。**只装信任来源的主题。**

---

## 3. theme.json

```json
{
    "id": "sample-note",
    "name": "示例：便签风",
    "description": "一句话介绍",
    "version": "1.0.0",
    "author": "你的名字",
    "engine": 1,
    "group": "color",
    "extends": "cloud",
    "flags": [],
    "body_class": "",
    "styles": ["assets/style.css"],
    "scripts": [],
    "admin_styles": ["assets/admin.css"],
    "admin_scripts": [],
    "preview": "preview.svg",
    "sort": 1000,
    "settings": [ … ],
    "blocks": [ … ]
}
```

| 字段 | 必需 | 说明 |
|---|---|---|
| `id` | 是 | 小写字母开头，字母、数字、短横线，2～40 个字符。必须和目录名一致 |
| `name` | 是 | 外观列表里显示的名字，40 字以内 |
| `description` / `version` / `author` | | 显示用 |
| `engine` | | 外观引擎版本，目前只有 `1` |
| `group` | | `layout`（会改页面结构）或 `color`（只改配色），只影响后台外观列表的分组 |
| `extends` | | 继承的主题 id（内置外观或别的上传主题）。见第 4 节 |
| `flags` | | 主题标记，影响默认布局和外壳脚本，见第 4 节 |
| `body_class` | | 额外加在前台 `<body>` 上的类名 |
| `styles` | | 前台加载的样式表，按顺序 |
| `scripts` | | 前台加载的脚本，放在页面最后、jQuery 和 Bootstrap 之后 |
| `admin_styles` | | 后台加载的样式表 |
| `admin_scripts` | | 可选；后台依赖加载后以 `defer` 加载的脚本，按脚本自身文件版本缓存，支持主题继承 |
| `preview` | | 外观列表里的预览图 |
| `sort` | | 外观列表里的排序，小的在前 |
| `settings` | | 站长可调的设置，见第 5 节 |

使用默认后台外壳时，`admin_scripts` 会自动加载。若主题自行覆盖 `templates/admin/head.mustache`，请在公共依赖之后保留 `{{#theme_scripts}}<script src="{{url}}" defer></script>{{/theme_scripts}}` 循环。后台动态换页保留外壳，脚本应识别新插入的页面根节点，避免重复绑定或观察自身渲染导致循环。主题包校验也会检查这些脚本引用的文件存在。
| `blocks` | | 主题自带的卡片，见第 7 节 |

内置外观的 `theme.json` 在程序的 `themes/<id>/` 下，可以参考；内置外观的 `legacy` 字段对上传的主题无效。

---

## 4. 继承、类名和标记

**继承**：`"extends": "cloud"` 表示在「蓝白清爽」的基础上改。父主题的样式表、模板、默认布局、主题卡片都照样生效，你的主题只写不一样的部分。可以多层继承，连自己在内最多 4 层。

**类名**：前台 `<body>` 上同时有子主题和所有父主题的类，比如 `theme-sample-note theme-cloud`；后台 `<body>` 上是 `admin-theme-sample-note admin-theme-cloud`。样式表里用子主题的类开头，就只影响你的主题，也压得过父主题的同名规则：

```css
body.theme-sample-note .navbar{ background: #fff; }
body.admin-theme-sample-note.admin-body .panel{ border-radius: 14px; }
```

后台的选择器要写 `body.admin-theme-xxx.admin-body`（两个类），因为后台公共样式就是两个类的，少一个优先级不够。

**标记**（`flags`）：

| 标记 | 作用 |
|---|---|
| `layout` | 布局型外观（侧栏、顶栏这类结构变化），`<body>` 上加 `layout-theme` |
| `studio` | 工作台家族：用工作台风的外壳和首页默认布局（`_shell@studio`、`index@studio`），`<body>` 上加 `studio-layout`，页面末尾加工作台脚本 |

标记沿继承链合并，继承了工作台风的主题自动带 `studio`。

---

## 5. 主题设置（settings）

让站长不改代码就能调颜色、圆角、图片、文字。在后台「外观设置」里，选中你的主题后会多一个「主题设置」面板。

```json
"settings": [
    {"key": "primary", "type": "color", "label": "主色", "default": "#d97706", "help": "按钮、链接的颜色"},
    {"key": "radius", "type": "number", "label": "圆角", "default": 14, "unit": "px", "min": 0, "max": 30},
    {"key": "texture", "type": "image", "label": "背景纹理", "default": ""},
    {"key": "tagline", "type": "text", "label": "标语", "default": "你好"},
    {"key": "dense", "type": "switch", "label": "紧凑模式", "default": 0},
    {"key": "mode", "type": "select", "label": "风格", "default": "a", "options": {"a": "甲", "b": "乙"}}
]
```

| type | 说明 | 输出成 CSS 变量 |
|---|---|---|
| `color` | `#rrggbb` | `--theme-<key>: #rrggbb` |
| `number` | 数字，可带 `unit`（`px em rem % s ms deg`）、`min`、`max` | `--theme-<key>: 14px` |
| `image` | 图片地址（站内相对路径或 http/https） | `--theme-<key>: url("…")` |
| `text` / `textarea` | 文字 | 不输出变量，模板里用 |
| `html` | 原样输出的一段 HTML（只有管理员能改） | 不输出变量 |
| `lines` | 多行文字，每行一条 | 不输出变量 |
| `switch` | 开关，值是 1 / 0 | 不输出变量 |
| `select` | 下拉，`options` 是 值→名称 | 不输出变量 |

- `key` 小写字母开头，字母数字下划线；变量名里下划线换成短横线（`primary_dark` → `--theme-primary-dark`）。
- 变量挂在 `:root` 上，前台、后台、404 页都有。样式表里这样用：`border-radius: var(--theme-radius, 14px);`
- **`primary` 和 `primary_dark` 是特殊的**：程序会把它们接到全站的主色变量上（前台 `--primary` / `--primary-dark`，后台 `--admin-primary` / `--admin-primary-dark`），按钮、链接、高亮自动换色，不用自己写一遍。
- 模板里用 `{{theme.settings.<key>}}` 取值。
- 最多 60 项。

---

## 6. 模板

模板是 [Mustache](https://mustache.github.io/mustache.5.html)，一种「没有逻辑」的模板语言：只能取值、判断有没有、循环，不能调用函数、不能执行代码。所以主题里的模板再怎么写也碰不到服务器。

### 常用语法

```mustache
{{name}}                  取值，自动转义 HTML
{{{title_html}}}          原样输出（只用在以 _html 结尾的值上）
{{#show}}…{{/show}}       show 为真时输出；如果是数组，对每一项循环
{{^show}}…{{/show}}       show 为假或空数组时输出
{{cfg.title}}             点号取下一层
{{> blocks/core/html}}    引入另一个模板（partial）
{{! 注释 }}
```

**转义约定**：程序给模板的数据里，名字以 `_html` 结尾的是已经处理好的 HTML，用三个大括号 `{{{x_html}}}` 输出；其余一律用两个大括号，自动转义。不要把普通值放进三个大括号里。

### 每张卡片的模板都能拿到

| 变量 | 内容 |
|---|---|
| `cfg.<key>` | 这张卡片在「页面布局」里填的配置（按卡片的配置项清洗过） |
| `theme.id` / `theme.name` | 当前主题 |
| `theme.settings.<key>` | 主题设置 |
| `theme.is_<标记>` | 有这个标记时为真，比如 `{{#theme.is_studio}}` |
| `theme.is_<主题id>` | 当前主题 id（短横线换成下划线）为真，比如 `{{#theme.is_sample_note}}` |
| `site.title_html` | 网站标题（原样输出） |
| `slot_html` | 容器卡片里放的子卡片渲染结果（原样输出） |

程序自带卡片还有各自的数据（文件列表、权限、统计……），名字见对应的系统模板。

### 覆盖程序的模板

在主题的 `templates/` 下放一个和程序同名的模板，就替换掉它。程序的全部模板在 `includes/templates/` 下，**先把原文件复制过来再改**，保留它用到的变量和元素的 id / class（页面脚本靠它们工作）。

查找顺序：当前主题 → 父主题 → …… → 程序默认。

可以覆盖的模板（`includes/templates/` 下）：

- 外壳：`shell/head`（`<head>`）、`shell/tail`（页面末尾的基础脚本）、`shell/sysmsg`（系统提示页）
- 后台：`admin/head`、`admin/shell_script`、`admin/theme_cards`、`admin/theme_settings`、`admin/theme_packages`
- 分享页文档头尾：`share/document_open`、`share/document_close`
- 每张卡片：`blocks/<组>/<名>`，比如 `blocks/shell/footer`、`blocks/index/filelist`，清单见第 9 节
- 卡片的脚本片段：`blocks/*/…_scripts`、`blocks/user/uc_script` 等（一般不要改）

`shell/head`、`shell/tail`、`admin/head`、`admin/shell_script` 里有全站必需的样式和脚本，改错了整站会坏，没把握就别动。

### 模板出错会怎样

- 上传时语法错误会被拒绝。
- 运行时主题模板出错（比如引用了不存在的 partial），程序记一条错误、改用程序默认模板，页面不会白屏。主题自带卡片没有默认模板可退，就不输出。
- 最近的模板错误显示在「外观设置 → 主题包」面板最下面。

---

## 7. 主题自带的卡片（blocks）

主题可以带自己的卡片，用来放横幅、说明块、链接组这类**纯展示**内容。它们没有 PHP，模板只能用 `cfg`、`theme`、`site`、`slot_html`（以及下面的 `lines`）。

```json
"blocks": [
    {
        "id": "welcome",
        "name": "欢迎横幅",
        "description": "首页顶部的大标题和按钮",
        "scope": "front",
        "pages": ["index"],
        "container": false,
        "schema": [
            {"key": "title", "type": "text", "label": "标题", "default": "欢迎"},
            {"key": "show_btn", "type": "switch", "label": "显示按钮", "default": 1}
        ]
    }
]
```

| 字段 | 说明 |
|---|---|
| `id` | 小写字母开头，字母数字下划线。卡片的完整 id 是 `theme.<id>`，比如 `theme.welcome` |
| `name` / `description` | 编辑器里显示的名字和说明 |
| `scope` | `front`（前台，默认）、`admin`（后台）、`both` |
| `pages` | 能放在哪些页面，省略表示任意页面。页面名见第 8 节 |
| `container` | `true` 表示是容器，可以往里放别的卡片，子卡片渲染结果在 `slot_html` |
| `schema` | 配置项，格式和第 5 节的 settings 一样 |

模板放在 `templates/blocks/theme/<id>.mustache`：

```mustache
<section class="my-welcome">
  <h1>{{cfg.title}}</h1>
  {{#cfg.show_btn}}<a class="btn btn-primary" href="./upload.php">上传</a>{{/cfg.show_btn}}
</section>
```

**多行配置**：`lines` 类型的配置项，程序额外给一份拆好的 `lines.<key>`：每行一项，`text` 是整行，按 `|` 拆成 `c1`～`c6`：

```mustache
{{! 配置：每行「名称|链接」 }}
{{#lines.items}}<a href="{{c2}}">{{c1}}</a>{{/lines.items}}
```

子主题继承父主题的卡片；同 id 的以子主题为准。一个主题最多 50 张卡片。缺模板的卡片不输出，并记进模板错误日志。

---

## 8. 布局

布局是一棵卡片树，存成 JSON：

```json
{
    "nodes": [
        {"id": "notice", "block": "common.notice"},
        {"id": "welcome", "block": "theme.welcome", "config": {"title": "你好"}},
        {
            "id": "main", "block": "core.box", "config": {"class": "container"},
            "children": [
                {"id": "list", "block": "index.filelist", "config": {"cards": 1}},
                {"id": "old", "block": "index.stats", "hidden": 1}
            ]
        }
    ]
}
```

| 键 | 说明 |
|---|---|
| `id` | 节点 id，同一页面里唯一，字母数字下划线短横线。编辑器里预览定位用 |
| `block` | 卡片 id |
| `config` | 卡片配置，没写的用默认值；卡片配置项里没有的键会被丢掉 |
| `hidden` | `1` 表示先不显示（保留配置，随时能打开） |
| `opts` | 通用选项（所有卡片都有，见下面），和卡片自己的 `config` 分开存 |
| `children` | 子卡片，只有容器卡片会渲染 |

最多 8 层、400 个节点。放在页面上不适用的卡片（比如把购买页卡片放进首页）不输出。

### 通用选项（opts）

每张卡片（包括后台面板）都能设，编辑器里在卡片配置下面的「通用选项」。没设的项不存；**一项都没设时卡片输出和原来逐字一样**。

| 键 | 取值 | 作用 |
|---|---|---|
| `who` | `login` / `guest` / `member` / `nonmember` | 只给登录用户 / 游客 / 付费会员（站长建的等级和管理员等级）/ 非付费会员看；服务端判断，不满足就不输出。只对前台页面有效 |
| `device` | `pc` / `mobile` | 只在电脑（宽度 ≥ 768px）/ 只在手机上显示 |
| `from`、`to` | `2026-11-01 08:00` 或 `2026-11-01` | 显示的起止时间（网站时间）；只写日期时 `to` 算到当天 23:59 |
| `mt`、`mb` | `0` `8` `16` `24` `40` `64` | 上 / 下外边距（px） |
| `pad` | `8` `16` `24` `40` | 内边距（px） |
| `maxw`、`center` | 数字 / `1` | 最大宽度（px）、限宽后居中 |
| `align` | `left` / `center` / `right` | 文字对齐 |
| `bg` | `#rrggbb` 或 `surface` `primary` `soft` `transparent` | 背景色；后几个取外观自己的颜色，换外观跟着变 |
| `color` | `#rrggbb` 或 `primary` `white` `muted` | 文字颜色 |
| `radius` | `0` `4` `8` `12` `20` | 圆角（px） |
| `shadow` | `sm` / `md` / `lg` | 阴影 |
| `border` | `line` / `primary` | 细线边框 / 主色边框 |
| `cls`、`css` | 类名 / 行内样式 | 高级：类名只留字母数字下划线短横线；行内样式带引号、尖括号、`url(`、`expression` 的整条丢掉 |

显示条件之外的任何一项设了，卡片外面会多包一层 `<div class="pan-blk …" style="…">`；卡片原来依赖「父元素 > 子元素」选择器的，包一层后可能要调样式。`device` 用到的两条样式随页面输出一次，不依赖外观样式表。

### 页面名

| 页面名 | 页面 | 页面名 | 页面 |
|---|---|---|---|
| `_shell` | 前台公共外壳（导航、侧栏、页脚） | `admin/_shell` | 后台公共外壳（导航） |
| `index` | 首页 / 文件列表 | `admin/index` | 后台首页 |
| `upload` | 上传页 | `admin/file` | 文件管理 |
| `file` | 文件页 | `admin/folders` | 用户文件夹 |
| `user` | 个人中心 | `admin/replace` | 覆盖记录 |
| `buy` | 购买页 | `admin/green_log` | 内容检测记录 |
| `login` | 登录页 | `admin/user` | 用户管理 |
| `edit` | 在线编辑 | `admin/order` | 订单记录 |
| `sponsor` | 赞助名单 | `admin/mail_log` | 发信记录 |
| `violation` | 违规公示 | `admin/level` | 会员等级设置 |
| `share` | 文件夹分享 | `admin/set-<mod>` | 设置页（site appearance file api user green iptype account） |
| | | `admin/set_script` `admin/set_stor` `admin/set_mail` `admin/set_pay` `admin/set_violation` `admin/set_sponsor` | 其它设置页 |
| | | `admin/update` | 程序更新日志 |
| | | `admin/login` | 后台登录页 |
| `page-<地址名>` | 站长新建的自定义页面（`page.php?p=<地址名>`） | | |

外壳布局里的 `shell.page` 卡片是「页面内容放在这里」的占位，不能删。

### 自定义页面

站长可以在编辑器里新建页面（比如「首页」「关于我们」），访问地址 `page.php?p=<地址名>`，内容就是布局 `page-<地址名>`。

- **自定义页面是网站内容，所有外观共用一份**：换外观时页面内容不变，只是样子跟着外观变。所以页面里最好用跨外观通用的卡片（第 9 节的「通用展示」组），别用只适合某个外观家族的卡片（`studio.*`、`cockpit.*`、`index.portal_hero`）。
- 新建的页面在站长摆卡片之前用默认布局：主题（及父主题）的 `layouts/page.json`，没有就用程序的 `includes/layouts/page.json`（一张横幅）。主题想给新页面一个好看的起点，就带一份 `layouts/page.json`。
- **直接写代码**：新建页面时选「空白代码页」，页面就是一张「代码」卡片（`core.code`），里面分 HTML、CSS、JS 三个代码框（高亮、行号、自动补全闭合标签），改完右边实时预览。CSS 输出成一段 `<style>`，JS 放在页面最后执行（可以直接用 jQuery 的 `$`）。「代码」卡片也能和别的卡片混着放，放进任意前台页面。代码只有管理员能改，原样输出，写什么就执行什么。
- **显示网站外壳**（页面设置里，默认勾着）：取消勾选后，这个页面不再套导航、页脚和外观样式，整页只有页面自己的内容，只带最基本的 `<head>` 和 jQuery，适合整页自己写。
- 任意一个自定义页面都可以设为**网站入口**：不带参数打开网站根目录 `/` 时显示它；文件列表经菜单「文件列表」（`./?list=1`）和带参数的链接（搜索、筛选、翻页）照常访问。默认没有入口，`/` 就是文件列表。

### 导航菜单

前台导航栏（`shell.navbar`）的菜单项在编辑器里配置：选「前台公共外壳」，点「导航栏」卡片，配置里的「菜单项」是一个可拖动的列表——内置项（文件列表、上传、赞助、购买、违规公示）可以排序、隐藏、改名、换图标，还能加自定义页面和链接。**菜单是网站级的**，所有外观共用，存在站点设置里，不在主题的外壳布局里；草稿 / 发布和布局一样。主题的默认外壳布局里也可以给导航栏写 `menu` 配置，只在站长从没配置过菜单时生效。

### 用哪份布局

一个页面实际用的布局按这个顺序找，找到就停：

1. 站长在后台「页面布局」里**发布**过的（固定页面按主题分别保存；自定义页面全站一份）；
2. 主题（及父主题）的 `layouts/<页面名>.json`；
3. 程序按标记准备的默认布局 `includes/layouts/<页面名>@<标记>.json`；
4. 程序默认布局 `includes/layouts/<页面名>.json`。

所以主题里的 `layouts/` 是**默认值**：站长没改过时生效；站长改过后以站长的为准，在编辑器里点「恢复主题默认布局」回到主题的版本。

### 后台页面的布局

后台页面的内容是程序捕获好的一个个**面板**（`admin.panel` 卡片，配置 `panel` 是面板编号）。布局能决定面板的顺序、外面包什么容器、隐藏哪些面板，面板里面的表单不变。各页面有哪些面板，看 `includes/layouts/admin/<页面>.json`，或者在编辑器里打开那一页。

---

## 9. 程序自带的卡片

`必需` 的卡片页面靠它工作，编辑器里不能删也不能隐藏。`容器` 可以放子卡片。

大多数卡片上原来写死的标题、说明、按钮文字都做成了配置项（默认值就是原来的文字，没改过时输出不变）：清空某段文字一般就是不显示它；带 `{名字}` 的会换成数字或链接（比如「今日还可上传 {n} 个文件」），每项的说明里写了有哪些。`switch` 类型的 `show_xxx` 是显示 / 隐藏卡片里的某一部分。快捷入口、快捷操作这类的 `links`（lines）一行一个「文字\|链接\|图标」，留空用程序默认的那几项。

**覆盖了程序模板的主题注意**：这些文字现在从 `{{cfg.xxx}}` 或 `xxx_html` 里取；继续用自己模板里写死的文字也能显示，只是站长在编辑器里改了不生效。

#### 前台

| 卡片 id | 名称 | 能放的页面 | 类型 | 配置项 |
|---|---|---|---|---|
| `buy.current` | 当前等级 | buy | — | `label`（text）、`show_limit`（switch）、`show_size`（switch）、`show_speed`（switch）、`show_traffic`（switch）、`show_upload`（switch）、`show_edit`（switch） |
| `buy.dialog` | 支付弹窗 | buy | 必需 | — |
| `buy.header` | 购买页标题 | buy | — | `title`（text）、`sub`（text）、`paid_ok`（text）、`paid_fail`（text） |
| `buy.methods` | 支付方式 | buy | — | `label`（text） |
| `buy.plans` | 套餐列表 | buy | — | `buy_text`（text）、`renew_text`（text）、`login_text`（text）、`count_text`（text） |
| `buy.tips` | 购买说明 | buy | — | `text`（textarea） |
| `buy.upgrades` | 补差价升级 | buy | — | `title`（text）、`sub`（text）、`name_text`（text）、`expire_text`（text）、`btn`（text） |
| `cockpit.head` | 问候栏 | 任意 | — | `guest_name`（text）、`summary`（text）、`upload_text`（text） |
| `cockpit.panel_dist` | 存储分布 | 任意 | — | `title`（text）、`sub`（text） |
| `cockpit.panel_feed` | 最近上传 | 任意 | — | `limit`（number） |
| `cockpit.panel_links` | 快捷入口 | 任意 | — | `title`（text）、`links`（lines） |
| `cockpit.quota` | 额度卡 | 任意 | — | `label`（text）、`sub`（text）、`ring_label`（text） |
| `common.ads_banner` | 广告位 | 任意 | — | — |
| `common.notice` | 站点公告 | 任意 | — | — |
| `common.permbar` | 权限条 | 任意 | — | `where`（select） |
| `common.reward` | 打赏码 | 任意 | — | `heading_bg`（text）、`qr_comment`（switch） |
| `common.subtitle` | 说明文字 | 任意 | — | `text`（text） |
| `core.code` | 代码（只能放前台页面） | 任意 | — | `html`、`css`、`js`（code，代码框） |
| `edit.editor` | 在线编辑器 | edit | — | `title`（text）、`save_text`（text）、`view_text`（text）、`mine_text`（text） |
| `file.preview` | 文件预览 | file | — | `download_text`（text）、`view_text`（text）、`office_text`（text）、`review_text`（text）、`blocked_text`（text） |
| `file.tabs` | 外链与管理 | file | — | `tab_link`（text）、`show_code`（switch）、`tab_code`（text）、`show_info`（switch）、`tab_info`（text）、`tab_manage`（text） |
| `file.tips` | 文件页提示 | 任意 | — | `title`（text） |
| `index.crumb` | 面包屑 | index | — | `root`（text）、`all_text`（text）、`mine_text`（text） |
| `index.filelist` | 文件列表 | index | — | `action_col`（select）、`cards`（switch） |
| `index.filterbar` | 类型筛选 | index | — | `tools`（switch） |
| `index.mac_drop` | 拖拽上传入口 | index | — | `title`（text）、`hint_size`（text）、`hint_free`（text） |
| `index.portal_hero` | 首屏上传区 | index | — | `kicker`（text）、`title`（textarea）、`desc`（textarea）、`trust`（lines）、`hint_size`（text）、`hint_free`（text）、`pick_btn`（text）、`login_title`（text）、`login_sub`（text）、`login_btn`（text）、`tip`（switch） |
| `index.preview` | 文件预览面板 | index | — | `title`（text）、`empty`（text）、`download_text`（text）、`copy_text`（text）、`link_label`（text）、`open_text`（text） |
| `index.stats` | 统计卡 | 任意 | — | `extra`（select） |
| `index.title` | 标题与搜索 | index | — | `cta`（text）、`mac_toggle`（switch） |
| `login.empty` | 无法登录提示 | login | — | `title`（text）、`text`（text） |
| `login.mail` | 邮箱登录与注册 | login | — | `tab_login`（text）、`tab_reg`（text）、`btn_login`（text）、`btn_reg`（text）、`forget_text`（text）、`forget_tip`（text）、`btn_reset`（text） |
| `login.oauth` | 快捷登录 | login | — | `divider`（text）、`choose`（text）、`tip`（text） |
| `login.title` | 登录标题 | login | — | `text_reg`（text）、`text_login`（text） |
| `share.file` | 分享文件预览 | share | — | `back_text`（text）、`media_note`（text）、`none_text`（text） |
| `share.heading` | 分享标题 | share | — | `eyebrow`（text）、`sub`（text）、`expire_text`（text） |
| `share.listing` | 分享文件列表 | share | — | `tab_folder`（text）、`tab_all`（text）、`empty_folder`（text）、`empty_filtered`（text） |
| `share.message` | 分享提示与解锁 | share | — | `error_title`（text）、`home_text`（text）、`lock_eyebrow`（text）、`h1_folder`（text）、`p_folder`（text）、`h1_file`（text）、`p_file`（text）、`pwd_label`（text）、`unlock_btn`（text）、`back_text`（text） |
| `shell.ads` | 广告位脚本 | _shell | — | — |
| `shell.footer` | 页脚 | _shell | — | `copyright`（text）、`runtime_label`（text） |
| `shell.navbar` | 导航栏 | _shell | 容器 | `menu`（menu，网站级菜单，见第 8 节）、`show_mine`（switch）、`mine_text`（text）、`login_text`（text） |
| `shell.page` | 页面内容 | _shell | 必需 | — |
| `shell.side_perm` | 我的权限 | _shell | — | `title`（text）、`show_traffic`（switch）、`show_upload`（switch）、`show_expire`（switch）、`show_plan`（switch）、`show_buy`（switch）、`buy_new`（text）、`buy_renew`（text） |
| `shell.side_today` | 今日上传 | _shell | — | `title`（text）、`tip_limit`（text）、`tip_free`（text） |
| `shell.studio_topbar` | 顶部搜索条 | _shell | — | `placeholder`（text）、`kbd`（switch）、`upload_text`（text） |
| `shell.studio_upsell` | 升级卡 | _shell | — | `title_new`（text）、`title_renew`（text）、`text`（textarea）、`btn_new`（text）、`btn_renew`（text）、`href`（text） |
| `sponsor.intro` | 赞助页标题 | 任意 | — | `text`（text） |
| `sponsor.list` | 赞助记录 | 任意 | — | `empty`（text）、`summary`（text） |
| `sponsor.pay` | 赞助收款码 | 任意 | — | `label_wx`（text）、`label_qq`（text）、`label_ali`（text） |
| `studio.hero` | 主视觉横幅 | 任意 | — | `kicker`（html）、`title`（html）、`sub`（html）、`tags`（html）、`slogan`（html）、`checks`（lines）、`feats`（lines）、`cta`（switch）、`cta_text`（text）、`badge`（switch）、`search`（switch） |
| `studio.panel_acts` | 快捷操作面板 | 任意 | — | `title`（text）、`links`（lines） |
| `studio.panel_drop` | 上传卡 | 任意 | — | `title`（text）、`sub`（text）、`btn`（text）、`feat1`（text）、`feat2`（text） |
| `studio.panel_feed` | 最近动态面板 | 任意 | — | `limit`（number） |
| `studio.panel_rights` | 我的权限面板 | 任意 | — | `extra_rows`（lines）、`vip_btn`（switch） |
| `studio.panel_store` | 存储空间面板 | 任意 | — | `title`（text）、`used_label`（text）、`count_label`（text）、`size_label`（text） |
| `studio.panel_today` | 今日上传面板 | 任意 | — | `title`（text）、`summary`（text）、`quota_label`（text） |
| `studio.promo` | 推广横幅 | 任意 | — | `title`（html）、`sub`（html）、`chips`（lines）、`slogan`（html）、`need_buy`（switch） |
| `upload.app` | 上传页挂载点 | upload | 容器 必需 | — |
| `upload.folder_target` | 上传目标文件夹 | upload | — | `label`（text）、`root`（text） |
| `upload.loading` | 加载动画 | upload | — | — |
| `upload.panel` | 上传面板 | upload | 容器 | `pick`（text）、`login`（text）、`storage`（text）、`show`（text）、`pwd`（text） |
| `upload.tips` | 上传提示 | upload | — | `title`（text）、`ip`（text）、`size`（text）、`nosize`（text）、`limit`（text）、`expire`（text）、`video`（text） |
| `user.acc_avatar` | 头像设置 | user | — | `title`（text）、`btn`（text）、`tip`（text） |
| `user.acc_binds` | 登录方式 | user | — | `title`（text） |
| `user.acc_nickname` | 修改昵称 | user | — | `title`（text）、`btn`（text） |
| `user.acc_password` | 密码 | user | — | `title`（text）、`btn`（text）、`tip`（text）、`nopwd_title`（text）、`nopwd_tip`（text） |
| `user.acc_profile` | 账号资料 | user | — | `title`（text） |
| `user.api_about` | API 说明 | user | — | `heading`（text）、`text`（textarea） |
| `user.api_create` | 创建 API 密钥 | user | — | `title`（text）、`btn`（text） |
| `user.api_docs` | API 对接文档 | user | — | `title`（text） |
| `user.api_keys` | API 密钥列表 | user | — | `title`（text）、`empty`（text） |
| `user.api_secret` | 新密钥展示框 | user | — | `title`（text）、`sub`（text） |
| `user.files_filters` | 文件类型筛选 | user | — | — |
| `user.files_hint` | 私密说明 | user | — | `text`（textarea） |
| `user.files_list` | 我的文件列表 | user | — | — |
| `user.files_toolbar` | 文件工具条 | user | — | `placeholder`（text） |
| `user.head` | 个人中心头部 | user | — | `title`（text） |
| `user.orders` | 订单记录 | user | — | `empty`（text） |
| `user.overview_cards` | 概览数字卡 | user | — | `files`（text）、`bytes`（text）、`today`（text）、`size`（text） |
| `user.overview_rights` | 权限与额度 | user | — | `title`（text）、`show_traffic`（switch）、`show_upload`（switch）、`show_expire`（switch）、`show_edit`（switch）、`show_buy`（switch） |
| `user.overview_types` | 文件类型分布 | user | — | `title`（text） |
| `user.tab` | 页签内容 | user | 容器 | `tab`（select） |
| `user.tabs` | 页签导航 | user | — | `label_overview`（text）、`label_files`（text）、`label_orders`（text）、`label_api`（text）、`label_account`（text） |
| `violation.intro` | 公示页标题 | 任意 | — | `title`（text） |
| `violation.list` | 违规公示列表 | 任意 | — | `empty`（text） |

**通用展示**（任意前台页面，跨 28 套外观都能用，颜色只取外观变量，适合首页和自定义页面）：

| 卡片 id | 名称 | 配置项 |
|---|---|---|
| `common.hero` | 横幅 | 标题、说明（多行）、主 / 次按钮文字和链接、配图、对齐（靠左 / 居中）、底色（面板色 / 主色 / 无） |
| `common.media` | 图文 | 图片、标题、说明、按钮、图片在左 / 右 |
| `common.buttons` | 按钮组 | 每行「文字\|链接\|primary」、对齐 |
| `common.features` | 特性网格 | 标题、每行「fa-图标\|标题\|说明」、每行几格（2 / 3 / 4） |

卡片里的链接只收 `http(s)://` 和站内相对地址，`javascript:` 之类会被丢掉。样式在 `assets/css/style.css` 的「通用展示卡片」一段（类名 `pc-*`），主题可以在自己的样式表里改。

「任意」指任意前台页面。卡片的数据在页面里才有意义（比如购买页卡片要放在购买页），放错地方的卡片可能什么都不输出。

#### 前后台通用

| 卡片 id | 名称 | 能放的页面 | 类型 | 配置项 |
|---|---|---|---|---|
| `core.box` | 容器 | 任意 | 容器 | `tag`（select）、`class`（text）、`dom_id`（text）、`style`（text） |
| `core.col` | 栏 | 任意 | 容器 | — |
| `core.cols` | 分栏 | 任意 | 容器 | `ratio`（select）、`gap`（select）、`valign`（select）、`stack`（select） |
| `core.html` | 自定义 HTML | 任意 | — | `html`（textarea） |

#### 后台

| 卡片 id | 名称 | 能放的页面 | 类型 | 配置项 |
|---|---|---|---|---|
| `admin.navbar` | 后台导航 | admin/_shell | — | — |
| `admin.panel` | 后台面板 | 任意后台页面 | — | `panel`（text） |

每张卡片的定义在 `includes/blocks/<组>/<名>.php`，模板在 `includes/templates/blocks/<组>/<名>.mustache`。

---

## 10. 后台「页面布局」编辑器

设置 → **页面布局**。

1. 上面选**主题**和**页面**。可以编辑没在使用的主题，换外观之前先把布局摆好。
2. 左边是卡片树：拖 <kbd>☰</kbd> 调整顺序，能拖进带文件夹图标的容器；眼睛图标隐藏 / 显示，还有复制、删除。
3. 点卡片名，在下面改它的配置；再下面是可折叠的「**通用选项**」，分「显示条件 / 间距与宽度 / 外观 / 高级」四个页签（显示给谁、电脑 / 手机、显示时间段、间距、宽度、背景、圆角、阴影、边框……，见第 8 节；页签上的数字是这组设了几项，选项说明在问号上），设了的卡片在树上带角标（仅登录、仅手机、定时、样式……）。显示条件不满足的卡片在预览里用虚线框标出来，访客看不到。
   要并排几列，加「**分栏**」卡片：选栏数和比例（2～4 栏），会自动建好「第 1 栏」「第 2 栏」……，把卡片拖进各栏；手机上自动叠成一列。
4. 「添加卡片」：加到选中的容器里，选中的是普通卡片就加在它后面。后台页面这里列的是这一页的面板。
5. 右边是**预览**，显示的是草稿。在预览里按住 <kbd>Alt</kbd> 点页面，左边选中对应的卡片。勾着「**点文字直接改**」（默认）时，预览里带虚线框的文字点一下就能改，回车或点别处完成、<kbd>Esc</kbd> 放弃，改完自动写回那张卡片的配置；链接、按钮里的文字也一样（点了不会跳走）。带 `{占位}` 的文字、链接地址这类只能在左边改。预览框比较窄，「只在电脑上」的卡片在里面看不到，点「新窗口打开」看电脑效果。宽屏下页面往下滚时预览停在窗口里，左边改参数时一直看得到效果。
6. 勾着「**实时预览**」（默认）时，每次改动都会自动存成草稿、右边马上刷新；取消勾选就回到手动的「保存草稿并预览」。满意了再 **发布**，发布之前访客看不到任何变化。
7. 「更多」里：丢弃草稿、恢复主题默认布局、导出 / 导入这一页的布局 JSON、退出预览模式。
8. 页面下拉框旁边：**新建页面**（填标题、地址名，选「从卡片开始」或「空白代码页」，可勾「显示网站外壳」「设为网站入口」）；选中自定义页面时还有「页面设置」（改标题、外壳开关、设 / 取消入口；地址名建好后不能改）和「删除页面」。
9. 写代码时点「**宽屏编辑**」把左边编辑区放宽，再点一次恢复。

**做一个在「文件列表」上面的首页**：新建页面（标题「首页」、地址名 `home`，勾「设为网站入口」）→ 往里加「通用展示」组的卡片 → 发布 → 页面选「前台公共外壳」，点「导航栏」，在「菜单项」里「添加菜单项 → 页面：首页」（页面默认加在最前面）→ 发布。

**预览模式**：打开编辑器时，浏览器会拿到一个半小时有效的预览凭证，这期间你在同一个浏览器里打开前台、后台，看到的都是**正在编辑的主题和草稿**，右下角有「正在预览草稿」的提示条，点「退出预览」恢复正常。只有你自己看得到，访客不受影响。

导出的布局 JSON 可以直接放进主题包的 `layouts/` 当默认布局。

---

## 11. 常见问题

**我的样式不生效。** 看 `<body>` 上的类名，选择器用 `body.theme-<你的id>` 开头；后台用 `body.admin-theme-<你的id>.admin-body`。改了样式要重新上传主题包；主题文件的地址带着按文件修改时间算的版本参数，重新上传后浏览器会取新文件。

**内置外观的样式在哪？** 内置外观的样式在程序的 `assets/css/style.css`（后台在 `admin.css`）里，按 `.theme-<id>` 区分。继承内置外观时这些样式照样生效。

**能不能在模板里写 if / 调函数？** 不能。Mustache 只能判断「有没有」。需要不同情况不同输出，用主题设置的开关（`{{#theme.settings.dense}}`）或卡片配置的开关。

**主题卡片能读数据库吗？** 不能。主题卡片只做展示；文件列表、统计这类数据用程序自带的卡片，可以覆盖它们的模板换样子。

**链接配置里能写 `javascript:` 吗？** 卡片配置只有管理员能改，程序不拦；但别这么写。

**升级程序后主题坏了？** 程序更新可能改卡片的数据和模板。覆盖过的模板要对照新版 `includes/templates/` 里的同名文件检查一遍。模板出错时页面会退回默认模板，错误记录在「主题包」面板最下面。
### Folio 2.5 后台浮层与用户编辑

Folio 的固定导航、全屏表格、Bootstrap backdrop、modal 层级依次为 1050 以下、1060、1070、1080，Layer 继续使用自己的较高层级。预览提示条在 Bootstrap 或 Layer 弹窗打开期间隐藏；后台动态卸载页面节点之前调用原 modal 隐藏生命周期，恢复滚动和补偿边距。

用户编辑增强复用 `admin/user.php` 的原表单节点、字段、隐藏余额与保存函数，仅重排主题中的显示。`theme.admin_users` 保留列表文案（59 项），独立 `theme.admin_user_editor` 提供 10 项编辑文案，避免超过引擎单卡 60 项上限；后者通过默认 `layouts/admin/user.json` 插入隐藏文案节点。两个编辑资源必须排在用户列表资源之后加载。已保存的站长布局仍优先；需要完整的新默认结构时先备份再恢复对应默认布局。

Folio 2.5.1 用户额度明细和次级操作使用 body 下的 1065 层浮层，高于全屏表格、低于 Bootstrap 遮罩。原节点在打开时移到浮层，关闭后归回原位置；刷新和动态导航须清理失效触点。展开内容不再参与行高，文案仍由卡片配置提供。
### Folio 2.6 设置工作区

`admin-settings.js` 提供 `FolioSettings.register(name, callback)`；适配器按 `ctx.key` 选择模块，每个工作区只初始化一次。`ctx.groupFields(form, groups)` 仅移动原 `.form-group`，保持同一表单归属；分区直接包含标题与原字段组，不能破坏控制条件显隐和 disabled 的祖先节点。动态切页后重新检测新工作区，原保存事件继续由 PHP 页面脚本处理。

Folio 的 19 份设置布局复用原 `admin.panel`，仅改变主题外壳和组织顺序；标题/说明及三套分组文案分别由独立主题卡提供，避免超过单卡 60 项上限。字段标签显式关联控件，修改提示不替代原保存结果；新样式局限于 `.folio-settings-workspace`。宽等级表保留可滚动容器，单元格建立定位上下文，避免绝对定位的辅助文本撑开页面。已保存的站长布局仍优先，新设置工作区需备份后恢复相应默认布局或自行合并。

Folio 2.6.1 的分区导航使用 sticky 单行布局，按顶栏与导航实际高度计算滚动偏移，隐藏分区从导航排除，并同步 aria-current 和横向可见范围。卸载时释放 ResizeObserver 并恢复原 scroll-padding-top；动态切页不累积导航。单面板标题含返回/操作入口时不能隐藏。未保存提示对比原表单的字段状态，排除搜索和纯动作表单，恢复原值后清除提示。广告动态新增行复用原控件并补齐移动端标签；等级及套餐操作移动完整原 POST 表单，必须保留隐藏字段与确认处理。

Folio 2.6.2 的公共设置适配器生成底部固定保存栏，使用原提交按钮的 click() 继续触发原表单校验、submitter 和处理器；不能改成直接 form.submit()，也不能合并各表单。仅收集有可编辑字段的 POST 配置保存入口，排除搜索、测试发信、行内删除/导入和弹窗；原保存行/按钮通过主题类隐藏但仍保留 DOM。范围按字段焦点或手动选择锁定，未锁定时随当前可见表单变化；隐藏驱动不可选，源按钮 disabled 同步，范围标题支持动态更新。固定栏按工作区实际边界定位，并给正文/滚动留底部占位，手机避开导航及安全区；动态卸载释放观察器并恢复原滚动偏移。新可配置文案 save_scope 属于 theme.admin_settings 卡。预览提示移入标题区，避免在页面上方额外占行。

Folio 2.6.3 使用独立 admin-table-menus.js 适配 Bootstrap Table 的 .keep-open 字段菜单，新增 admin_scripts 资源项。原菜单不搬离父节点，字段复选框及 Bootstrap 事件继续使用；显示时记录原 style，按工具条边界固定定位，空间不足时向上展开并限制滚动高度，避开顶栏、底部导航及保存栏。菜单层级为1065，必须覆盖 Bootstrap Table 默认1001规则，但不能用覆盖侧栏代替边界定位。关闭/卸载恢复原 style，resize及滚动重新计算；scroll事件 target 可能为 Window，调用 contains 前须检查 Node。工具组 margin 简写须保留 margin-left:auto，避免用户/文件/覆盖页重现左侧定位。

Folio 2.6.4 的 transfer_intro 保留原 title/text，新增 steps_label/step_options/step_files/step_links 四个文案配置，仍在上传Vue挂载点之外。介绍区采用三列紧凑布局，中小屏顺序折行。Folio公告条原 margin:-28px 会藏进固定顶栏，主题用margin:0和sticky修正，top随顶栏断点76/64px，z-index1030低于顶栏、侧栏和弹窗；仅有公告时设置相应scroll-padding-top。原公告HTML/链接及script_manager动画保持，不改全局广告服务或用户配置。

Folio 2.6.5 对齐维护：Bootstrap 的 `.row`、`.panel-body`、`.nav-tabs` 改成 flex/grid 时，需移除其用于清浮动的 `::before/::after`，否则伪元素会成为布局项并制造空格。外观卡片采用可收缩的网格轨道，预览图显式 `width/height:100%`，不能依赖 overflow 隐藏固有宽度。文件页保留原复制节点，只由主题调整标签/按钮网格及手机页签；前台昵称输入框允许收缩，避免窄屏把保存按钮挤到下一行。

### Folio 2.7 个人概览

`user.overview_rights` 和 `user.overview_types` 使用主题覆盖模板，`assets/overview.css` 为独立样式，不依赖改动默认布局，因此已保存布局中的这两张卡也能呈现新结构。原卡片cfg开关、购买条件和空间包明细保留，新增标签配置在原权限卡schema内（总计25项）。公共数据回调增加只读的traffic_usage/upload_usage/storage_usage展示数据，原字段保留，旧28套主题渲染输出已比对一致。百分比与包余量来自原计量函数，超额进度条宽度限制100但实际百分比保留；不限流量未计量时不显示虚假的0用量。

会员名`level_display_name`仅在可严格往返验证的UTF-8/Windows-1252误编码情况下修正，原`level_name`及数据库不变；正常中文、拉丁文字、HTML转义和无iconv时回退保持有效。原space_meter_css_html仍输出，防止一次性样式被消耗而影响其他组件。

### Folio 2.8 手机导航

小于768px时以独立四栏导航替代桌面rail：文件、上传、我的及更多。`shell.navbar`提供只读mobile展示数据，核心入口仅取原菜单中已配置且可见的项，次要菜单和自定义链接保留在更多面板；原桌面数据和28套旧主题输出不变。空菜单仍沿用系统默认菜单语义，全部隐藏的菜单不会被重新添加。

手机标签及更多面板文案可在原导航栏卡片配置中修改。独立`mobile-nav.css`处理等宽、选中态、底部安全区与预览提示，`mobile-nav.js`增强原生details面板的Escape、焦点循环、关闭返回及切回桌面的滚动解锁。无此脚本时仍可展开菜单并使用链接。我的入口指向个人概览，更多中保留我的文件及账号入口。桌面导航模板原节点保留。

### Folio 2.9 概览与侧栏密度

独立`density.css/js`按用户最新要求将个人导航置顶、今日上传/权限信息置底（auto上边距及16px最小内间距），短屏沿用整个侧栏滚动。个人中心侧栏仅从原`.usercenter .uc-tabs`生成真实可用链接，不推算订单/API权限；标题沿用已有`account_label`配置，当前链接增加aria-current。桌面1024px以上且增强成功时隐藏重复页签，手机/平板及脚本不可用时原页签始终保留。首页与上传页不生成空的个人菜单。

会员标题合并为图标/标签/等级组合，上传限制改为同行双摘要，原购买入口、会员期限、加量包、用量数据与显示开关保留；标题与统计间距收紧，权限卡同高。仅修改Folio模板和资源，基础CSS bundle和数据库不变。

### Folio 2.9.1 统一滚动条

`assets/scrollbars.css`在前台styles与后台admin_styles各加载一次，仅作用于Folio的html、body和内部滚动区域。Chromium/Safari以伪元素绘制10px轨道、透明边距内6px圆角滑块，悬停和拖动颜色加深，移除箭头；深色导航使用独立滑块色。Firefox使用标准scrollbar-width/color，系统高对比模式使用Canvas/CanvasText/Highlight。不添加滚动容器或浮层，不改变原overflow、侧栏底部对齐和原生滚动事件；动态后台页面自动继承样式。

### Folio 2.10 白色侧栏分区

`sidebar.css`在共享滚动条样式之后加载，仅对前台白色sidebar和后台白色导航隐藏轨道；页面/详情及其他区域继续使用共享样式。保持overflow:auto，短屏、长目录和展开权限不会被裁切。前台分类双列，目录包装为默认展开的原生details，原data-folio-folders节点及工作区刷新逻辑保持。

主题覆盖`side_today`和`side_perm`，保留原卡片数据和cfg显示开关，空间计量保持可见，完整权限收进默认关闭的原生details，购买入口保留在外部。侧栏新增标签作为主题设置提供，原卡片配置不迁移。没有新增JS依赖或滚动容器，Space/Enter和无JS原生折叠可用；上方导航保持，下方上传/权限摘要依旧靠底部。

### Folio 2.11 四页面上下文侧栏

导航覆盖模板增加默认隐藏的站点菜单和本页导航，独立`context-sidebar.css/js`只增强index/upload/sponsor/violation四页；个人中心及游客m=mine直接跳过。站点菜单沿用原nav_left和show_mine，保留排序、隐藏、功能开关、自定义标签/链接及外链行为，不在JS中硬编码启用入口。

本页定位目标只读查询实际DOM：文件浏览/原搜索框、上传区/原选项/上传提示、已存在的赞助图片区域/名单、公示记录。点击滚动并聚焦原目标，手机关闭抽屉，不触发上传/提交；每次点击重新解析目标，适配原列表刷新。列表摘要来自原filelist-summary，上传步骤来自原主题介绍，采用textContent复制，不编造总量或规则。公共文件分类置于工具入口上方，摘要紧凑显示，避免常规桌面侧栏超高。保留原分页、Vue挂载点及上传字段。

### Folio 2.12 后台紧凑标题区

`admin-density.css`在后台样式末尾覆盖八类工作区标题：文件、用户文件夹、覆盖、用户、订单、发信、总览、设置；标题22px、说明/动作同行并允许换行，重复眉题隐藏，桌面动作36px，手机44px。顶部间隙统一16px，筛选、统计、章节导航与原表单结构保持。窄手机文件状态按钮两列，避免挤出页面。

`admin-density.js`只移动原`#panPreviewBar`至当前标题行，普通页面回退至原panel-heading；保留原节点与退出预览事件。单个body直接子节点observer处理后台动态换页，加载守卫避免重复绑定；不监听表格内部变化。设置页保留原章节/悬浮保存逻辑，移动端预览提示与标题自然适配。前台不加载此组资源。

### Folio 2.15 后台文件工作区

`admin/file`默认布局将筛选与表格集中到`.folio-files-library`。`admin-files.js`保留原`#searchToolbar`及五个命名控件，只移动原节点：状态与原Bootstrap工具进入结果工具栏，搜索保持一行，用户ID/状态/排序可展开，存在用户或排序条件时自动展开；收起不清空值，条件数仍可见。新增刷新、本页选择与三个文案字段（筛选、刷新、窄屏全选），原批量操作仍代理原`operation()`，仅有选择时显示批量栏。结果计数仍取表格实际`totalRows`，不添加全站伪统计。

原表格全屏与字段勾选保留；原工具节点移到工作区顶部，`admin-table-menus.js`在文件页以工作区为边界定位字段菜单，其它页保留原边界。紧凑列表与手机卡片仍渲染原行/动作，完整字段与视图切换保持。布局增强兼容旧默认结构；主题升级不写入或覆盖站长已发布的布局。程序1645/DB1037保持，无需重建基础CSS bundle。

### Folio 2.14 快捷管理卡片选择

2.14.1：侧栏生成的快捷锚点带`data-admin-nav-shortcut`标记。动态壳的`findAdminNavLink()`查找正式菜单时跳过该代理及以`#`开头的本页定位链接；点击代理仍由原动态处理器执行。避免同URL的快捷入口排在正式菜单前而错误选中home，也避免历史URL变化时片段链接随当前地址解析、误归总览。找不到正式菜单的自定义地址保留原整页跳转回退，不修改查询参数或用户配置。

后台总览的常用管理卡片和侧栏均提供“自定义”按钮。`admin-shortcuts.css/js`提供原生模态抽屉：从实际后台菜单生成可勾选的管理卡片，已保存的自定义链接保留，支持搜索、移除、拖拽及按钮排序、额外链接、新窗口和最多12张限制。保存后原地同步主区域与侧栏；取消或 Esc 放弃本次修改。抽屉中部独立滚动，保存栏固定可见，模态关闭后恢复焦点与背景滚动。

入口仍存于`theme.admin_shortcuts`的`items`配置中，新增`links`结构化字段类型；布局编辑器不要求手写JSON，渲染使用`link_lists.items`。新增专用`adminShortcutsSave`接口复用后台登录与来源检查，只更新Folio总览的快捷入口配置，保留其它布局节点和卡片参数，拒绝覆盖未发布草稿和过期修改，数据库版本不变。链接只接受站内相对地址及http(s)，名称/说明通过文本节点或Mustache转义输出。其它主题未使用`links`时渲染路径不变。

### Folio 2.13 总览侧栏

后台导航模板的home分组增加默认隐藏的快捷管理/本页概览容器，`admin-home-sidebar.css/js`仅在实际`.folio-overview`存在时填充。快捷管理复用原`.folio-overview-shortcuts`链接/标签/图标，保留既有后台动态导航选择器；分区链接由实际metrics/distribution/server/version区块生成，缺少目标不生成空链接。新标题使用主题设置，其他分区名称来自原面板标题。

分区定位扣除固定顶栏高度，支持Enter与程序焦点，手机定位后关闭抽屉；滚动更新aria-current，页末同排服务器/版本区保留当前选择。离开首页时移除滚动/resize监听并清空首页侧栏，返回只生成一份，原首页统计与其他菜单不变。body observer只监听直接子节点，模块加载守卫避免重复。

### Folio 2.16 会员等级工作区

`admin/level` 默认布局加入 `theme.admin_levels_labels`（29项可配置文案），独立 `admin-levels.css/js` 在原设置适配器之后增强。原等级表的编辑、删除、导入节点移入卡片，原表单仍处理保存；未加载增强时保留原表格和表单。新增无 `name` 的名称/说明显示输入框，只有实际输入才同步原命名字段，严格可逆的历史乱码显示修正不改变原 `data-*` 或数据库。动态换页卸载滚动监听；列表不展示保存栏，编辑页保留四分区吸顶导航及原悬浮保存。站长已发布的布局优先，不会强行覆盖。

### Folio 2.17 套餐分类浏览

`admin/set_pay` 默认布局加入 `theme.admin_plans_labels`（19项配置），独立 `admin-plans.css/js` 复用设置services适配器准备的原表格行。按 `plan-edit` 的原 `data-category/kind/enable` 分组筛选；无编辑节点的旧套餐按原分类/类型列判别停售，空分类独立处理。原15命名字段、AJAX接口和动作节点保持。只读显示修正不改原属性/值。`planTbody` 服务端替换后重建分组、计数和下拉，保留有效筛选；自身分组节点与已增强行标记避免MutationObserver递归。卸载断开observer和取消待执行帧。手机下拉与桌面按钮共享分类状态，二者均无name。站长已发布布局仍优先。

### Folio 2.17.1 用户退出入口

前台公共navbar覆盖模板补齐原 `./login.php?logout=1`，桌面顶栏与手机更多入口均受 `userlogin` 和 `logged_in` 双重条件限制；不绑定站点菜单配置，仍使用原退出确认。Folio新增 `logout_label` / `logout_confirm` 两个主题设置，后者在转义的 `data-confirm` 中输出，onclick只读取属性，避免引号进入JS字符串。桌面44px按钮、手机更多全宽44px退出行；不改变旧28主题模板和login.php的Cookie清理/回跳逻辑。


### Folio 2.18 账号菜单与登录页

`account-menu.css/js` 将顶栏账号改为原生 details/summary，设置与退出在同一浮层。JS提供外点、Escape、焦点离开和手机更多互斥，无JS仍可展开；退出继续读取转义后的 data-confirm 并调用原 confirm/登录路由。

`layouts/login.json` 提供独立品牌栏、欢迎说明与表单双栏，手机隐藏辅助插画；新增 theme.auth_brand/auth_welcome 卡片和三个 login 覆盖模板。auth-page 资源仅在实际登录工作区增强标题/页签状态和密码显示，不接管认证或验证码请求。输入控件显式清除旧 margin，确保验证码输入和按钮同高同基线；公告只在独立登录画布内吸顶至0，完整导航隐藏，避免覆盖品牌栏。

原 login.mail 字段ID、required/maxlength、自动填充、onsubmit、发码/刷新钩子及开关保持。QQ/微信按钮来自原配置，展示脚本以 textContent 补可见的原 title 标签。已发布登录布局优先；新双栏需备份后恢复登录默认布局，不覆盖用户配置。程序1645/数据库1037不变，独立主题资源无需重建基础CSS bundle。


### Folio 2.19 上传控制台与登录公告

`upload-console.css` 为上传页提供一个全宽工作台，保留 `#app/#fileInput/#file/#folder/#csrf_token/#uploadFile` 和原 Vue 字段/处理器。选项仍在拖放区下方，存储分支用三列、普通分支两列，手机单列；传输任务显示实际队列数量、空态、原进度与分享动作。覆盖基础bundle时匹配 `#app>.row:has(#fileInput)>div[class*=col-]` 的完整优先级，并清除原标题的 important 外边距，避免辅助区缩成内容宽度。仅独立主题CSS改变，不需重建基础bundle。

上传提示沿原块数据提供大小、数量、到期、IP与审核信息，宽度随工作台；`theme.upload_support` 只是可折叠容器，子节点保留 `common.reward` 原开关/标题/图片，手机沿原隐藏规则。旧无效的 common.permission 默认节点移除，未新增权限计算。新布局不覆盖站长已发布配置；原结构也由作用域CSS扩展宽度。

Folio 中存在 `.loginpanel` 的页面隐藏 `.theme-announcement-bar` 并将 scroll-padding-top 设为0，覆盖2.18登录公告置顶的旧做法；不改全站公告配置、动画或上传页的顶栏下吸顶行为。`context-sidebar.js` 增加真实任务区定位，标题从主题设置读取；移除重复步骤介绍后，原脚本自动不生成步骤摘要。


### Folio 2.20 默认文件视图

主题设置增加 `file_view` select（grid/list，默认grid），沿用原主题设置生成、保存和选项白名单；57个设置未超过60项限制，不新增数据库字段。后台位置为外观设置中的主题界面设置。

Folio head以转义的 `data-folio-default-view` 传入有效默认值，内容绘制前读取合法的 `folio.fileView` 个人记忆并同步body视图类；workspace使用相同优先顺序并同步按钮aria-pressed。无有效记忆或localStorage不可用时回退站点默认；仅手动切换写入个人记忆，初始化不再写，避免未操作的访问固定为网格。已有有效记忆（包括旧版本写入的值）保持优先，清除后跟随站点默认。文件列表、我的文件和原局部刷新保持。

### Folio 2.21 上传与任务工作区

上传页改用 `.folio-transfer-composer` 和 `.folio-transfer-feedback` 两个工作区。桌面左侧为新建上传，访问选项紧接拖放区下方；右侧展示本批次任务、成功数量、文件状态与链接。1099px及以下合为单列，767px及以下使用任务卡片和44px操作按钮。长文件名允许换行，任务列表跟随整页滚动。

继续保留原上传字段、Vue绑定、队列状态和链接复制处理器，不新增上传协议或后端逻辑。空态、忙碌态与完成提示均使用原上传器数据；未上传测试状态仅用于隔离页面的布局验证。样式集中于 `upload-console.css`，不需重建基础bundle；已发布的自定义布局仍优先，完整新结构需使用上传默认布局。

### Folio 2.22 上传页支持入口

`theme.upload_support` 保留原 `common.reward` 子块的显示条件和图片数据。`upload-support.js` 沿主题原 scripts 资源机制加载，将原 details 节点移到同组上传提示标题右侧，不覆盖站长已发布布局；不存在提示块时保留原位置作为回退。

增强后的图片容器放在 body 中，按入口坐标固定定位并避让顶栏/公告。原生 details 负责按钮与键盘展开，脚本同步 aria-expanded、关闭和焦点恢复；外点/焦点离开/Esc/窗口失焦收起，滚动时更新坐标，入口离开视口时收起。关闭按钮说明 `close_label` 可配置。禁用JS时使用原生 details 行内展开，不保留220px侧列。手机仍隐藏；短屏允许浮层内容内部滚动以保留关闭入口。

### 登录页不加载公告与广告

`login.php` 仅在正常HTML分支、输出header前设置请求内 `_theme_auth_page` 标记。公共 `common.notice`、`common.ads_banner` 与 `shell.ads` 数据回调在该标记下不渲染，公共外壳向head/tail传入 `is_auth_page`，系统head和Folio head、公共tail据此跳过AdSense标记与脚本。注册/找回与登录共用同页，因此适用相同条件；不改认证AJAX、后台广告配置或数据库。自定义外壳应沿用该条件，避免自行写死广告加载器。
