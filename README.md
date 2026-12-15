# 🌈 彩虹外链网盘

基于 [netcccyun/pan](https://github.com/netcccyun/pan) 二次开发的 PHP 网盘与外链分享程序，适用于文件分享、图床和音视频外链。提供多存储、用户与会员体系，以及可自定义的前后台主题。

[使用手册](docs/user-guide.md) · [更新日志](CHANGELOG.md) · [主题开发](docs/theme.md) · [源码仓库](https://github.com/hefollo/pan)

## 主要功能

- **文件与外链**：多选、粘贴、拖拽及文件夹上传；图片、音视频、文本与代码预览，批量管理和在线编辑。
- **目录与分享**：多级文件夹、复制移动、密码与有效期；Folio 网格和列表显示密码锁标识；目录操作和文件列表局部刷新。
- **用户体系**支持邮箱注册登录、[邮箱验证码找回密码](docs/user-guide.md#找回密码)、QQ / 微信快捷登录、账号绑定与头像设置。登录页无跑马灯和广告。
- **会员与套餐**：等级权益、补差价升级、上传数量/大小/速度限制、空间与上传/分享流量额度及附加包。
- **支付与运营**：支付宝当面付、易支付、订单记录、邮件通知、赞助与违规公示；[后台配置 AdSense 广告](docs/adsense.md)。
- **多存储与 API**：本地、对象存储、WebDAV、OneDrive、OpenList 等；多存储实例、上传密钥和访问控制。
- **内容与管理**：云接口、本机模型与[AI 图片/视频检测](docs/ai-content-check.md)，可选本机 + AI 双重检测，人工审核、覆盖记录审计、用户管理和后台在线更新。
- **主题与布局**：Folio 网盘工作区与页面动态切换、文件预览与分享工具、在线编辑工作台、页内密码访问、账号菜单与登录界面、上传传输工作区、套餐分类筛选、默认网格/列表设置与主题设置分类搜索；保留原有 28 套主题及页面布局编辑。

详细操作和界面截图见[使用手册](docs/user-guide.md)。

## 环境要求

- PHP **7.4 或以上**，启用 cURL 扩展。
- MySQL / MariaDB。
- 上传主题包需要 zip 扩展（`ZipArchive`）；头像处理建议启用 GD。
- 视频内容检测需要 ffmpeg。
- 当前程序版本 `VERSION`：**1648**；数据库版本 `DB_VERSION`：**1037**。
- 当前 Folio 主题版本为 **2.35.0**。

## 安装与升级

### 首次安装

1. 下载源码并上传到网站目录，准备数据库。
2. 安装 PHP 依赖；源码仓库不包含 `includes/vendor/`，在 `includes/` 目录执行：

   ```bash
   composer install --no-dev --optimize-autoloader
   ```

3. 访问 `/install/`，按提示完成安装。
4. 保存安装完成页显示的管理员密码；随机密码只显示一次。

### 升级已有站点

1. 先备份数据库、配置和用户文件。
2. 更新配套源码与资源，保留原站点配置和运行数据；依赖变化时重新安装或完整上传 `includes/vendor/`。
3. 访问 `/install/update.php` 完成升级，数据库版本变化时必须执行。

后台在线更新会保留 `vendor`，不能代替依赖安装。各历史版本的数据迁移、更新源和回退说明见[安装与升级](docs/user-guide.md#安装与升级)及[在线更新](docs/user-guide.md#在线更新)。

### 主题使用

在后台“外观设置”选择主题，在“页面布局”中编辑卡片。站长已发布的布局优先，新默认布局不会自动覆盖；采用新布局前请备份，再恢复对应默认布局或手工合并。

- [主题使用与配色](docs/user-guide.md#外观主题)
- [Folio 使用说明](themes/folio/README.md)
- [主题包与布局开发](docs/theme.md)

## 文档导航

| 内容 | 文档 |
|---|---|
| 功能配置、用户与会员、存储、API、界面预览 | [使用手册](docs/user-guide.md) |
| 程序与主题的版本变化 | [更新日志](CHANGELOG.md) |
| 主题包、卡片与布局开发 | [主题开发文档](docs/theme.md) |
| 前后台界面验证范围与限制 | [界面审查记录](docs/interface-audit.md) |
| 上游功能整合与依赖升级 | [上游整合说明](docs/upstream-integration-20261124.md) |
| 存储 SDK 版本与兼容性 | [SDK 兼容说明](docs/storage-sdk-compatibility.md) |

## 开源许可

本项目采用 [GNU AGPL-3.0](LICENSE)。移植自 [OpenList](https://github.com/OpenListTeam/OpenList) 的存储驱动遵循同一许可；原项目的 MIT 声明与二次开发署名保留在 [NOTICE](NOTICE) 中。

允许使用、修改、分发和商用；分发或通过网络提供修改后的服务时，须按许可公开对应源码并保留版权声明。第三方资源遵循各自许可。

感谢原作者与社区贡献者。交流社区：[LINUX DO](https://linux.do/)。
