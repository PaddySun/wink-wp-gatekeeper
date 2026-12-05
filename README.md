# Wink WP Gatekeeper

![版本 0.9.9](https://img.shields.io/badge/version-0.9.9-FF4D4F)
![WordPress 6.0+](https://img.shields.io/badge/WordPress-6.0%2B-21759b?logo=wordpress&logoColor=white)
![PHP 8.0+](https://img.shields.io/badge/PHP-8.0%2B-777bb4?logo=php&logoColor=white)
![许可证 GPL-2.0-or-later](https://img.shields.io/badge/license-GPL--2.0--or--later-blue)

**Wink WP Gatekeeper**（中文站点经自带翻译包显示「Wink WP 保安」）是一款面向自托管独立博客的 WordPress 门卫插件：**评论验证、登录验证（含注册与找回密码闸）、内容审核三闸一体**，验证码与云端内容审核能力驱动化可插拔。对真人眨眨眼，对机器人睁着眼。

## 下载与安装

- [GitHub 仓库](https://github.com/PaddySun/wink-wp-gatekeeper)
- 最新版本：**v0.9.9**（2026-12-01），安装包 `wink-wp-gatekeeper-v0.9.9.zip`，包内目录 `wink-wp-gatekeeper/`，从 [GitHub Releases](https://github.com/PaddySun/wink-wp-gatekeeper/releases) 下载。
- **md5**：`0e98d3943e010cbe731fb26c5a81c835`（1,097,047 字节）。校验方法见 [docs/release/0.9.9.md](docs/release/0.9.9.md)。
- 也可在仓库工作区自行构建：`tools/build-zip.sh v0.9.9`（从 v0.9.9 标签树产出发行 zip）。不要将 GitHub 页面提供的「Source code (zip)」当作安装包——其与发布工件的字节不一致，md5 校验必然不符。
- 环境要求：WordPress **6.0+**、PHP **8.0+**。

安装：WordPress 后台「插件 → 安装插件 → 上传插件」选择 zip 上传并启用；激活时自动创建事件表并写入默认配置，随后在「设置 → Wink WP Gatekeeper」完成所选驱动 的凭据配置。升级请同样用「上传插件」覆盖（升级不触发卸载清理，数据原样保留，缺失配置项由迁移机制补齐）；卸载请走后台「插件 → 删除」，会执行全量数据清理。

## 主要功能

- **三闸一体**：评论闸、登录闸（含注册与找回密码闸）、内容审核闸统一编排——闸是编排者，驱动是执行者。
- **驱动化可插拔**：全部驱动经驱动注册表接入，换驱动零代码改动。验证码驱动：阿里云验证码 2.0（新装默认）、腾讯天御 2.0，另有 hCaptcha / Turnstile / 极验等休眠注册位；云端内容审核驱动：DeepSeek（默认优先）、OpenAI 兼容 / OpenAI 自定义、百度文本审核、阿里云内容安全（增强版 PLUS）、腾讯云 TMS，站内规则 LocalRules 常在兜底；IP 信誉：AbuseIPDB。
- **八 Tab 设置后台**：总览 / 验证码 / 内容审核 / IP 信誉 / 文案工坊 / 统计 / 工具 / 站点增强；颜色跟随 WordPress 管理界面明暗配色，复杂参数收进「⚙ 高级」折叠，保存按钮悬浮右下角任意 Tab 可存。
- **首次启用配置向导**：全新激活自动进入四步配置向导（欢迎 → 人机验证 → 内容审核 → 完成），每步可保存、全程可跳过，总览页常驻「继续配置」入口可随时再入；向导内附两种提交触发模式的真实操作录屏（动图 WebP）。
- **无按钮模式**（0.8.4 起默认）：前台不再渲染独立「完成人机验证」按钮，访客点击「发表评论 / 登录」等原生提交按钮即触发人机验证，验证通过自动续提交（AJAX 提交主题兼容）；设置页一键回退「经典专用按钮」模式，无 JS / 组件失败自动落回经典形态，服务端校验始终兜底。
- **信用免验**：人机验证通过后进入 10 分钟免验窗口，正常真人不被重复打扰；同一表单在窗口内连续 5 次密码错误即撤销免验（反摊薄），成功登录即重置。
- **事件可观测**：全链路落事件记录（`WK-` 前缀事件 ID），统计页与拦截记录可查；拦截记录一键导出 CSV——仅含时间 / 结果 / 闸 / 原因 / 事件 ID 五列，无账号、无邮箱、无评论正文、无 IP。
- **CC 防线**：评论提交按 IP 限速（默认 30 次/小时/IP）+ XML-RPC multicall 每请求折叠放行一次。
- **兼容层**：Akismet / Wordfence / FluentComments / WP Armour 统一兼容层——每个目标一个模块、检测只读零写入，FluentComments AJAX 管线内经其官方 filter 回注册评论闸；检测到官方 hCaptcha 插件接管评论验证时自动让位（M4 起的让位协议）。
- **与 Paddysun Newsprint 主题（v1.2.0+）深度适配**：块主题经 WP 核心 comments 区块渲染评论表单，插件把验证容器注入原生提交行——主题侧零改动；证据与验证边界见下「兼容性」。
- **国际化**：源码全英文并随包自带 zh_CN 翻译包（pot/po/mo 随插件分发），中文站点开箱中文、英文站点开箱英文（文本域 `wink-wp-gatekeeper`）。

## 最新版本：0.9.9（2026-12-01）

- **向导保存提示条恰一条且不被搬移**：修复「设置已保存」提示条出现两条，且可能被第三方后台脚本搬进隐藏的步骤面板、导致保存后反而看不到提示的问题——插件先收走核心提示条再自绘一条（第三方搬移脚本不匹配的插件自有标记），位置固定在向导头部、任何步骤面板之外；Tab 页保持原生通道不动。
- **向导第四步「测试凭据」按钮全部复活**：值班清单上每个驱动各有一份测试按钮，此前脚本只绑住页面上第一份，第四步的按钮点了没反应；现已全部绑定，且各自把结果写进自己作用域内的结果行。
- **与 Paddysun Newsprint 主题（v1.2.0+）深度适配点名披露**：见下「兼容性」；中文翻译包同步承载同一「深度适配」口径，i18n 零新增键。
- **向导实录 GIF 换为动图 WebP**：两支录屏帧数与总时长逐值保持，体积 506,516B → 70,600B（约 1/7）；无限循环与「减弱动效」语义不变；发行 zip 从约 1.52MB 缩到约 1.09MB。
- 质量门：测试 2457 → **2479 项** / 断言 15943 → **16019 次**全绿（phpunit 12.5.43/12.5.44 双引擎门），phpstan 88E 持平。

下载与校验见顶部「下载与安装」；完整发布说明见 [docs/release/0.9.9.md](docs/release/0.9.9.md)。

## 效果展示

**后台仪表盘「今日态势」挂件**——四闸系统健康、第三方调用配额与当日拦截/待审一览：

![后台仪表盘今日态势挂件](docs/img/admin-dashboard-widget.png)

**无按钮模式实录**——点「发表评论」即触发人机验证，通过后自动续提交（向导内嵌的同款动图）：

![无按钮模式实录动图](docs/img/demo-nobutton-mode.webp)

**经典专用按钮模式实录**——一键回退后的形态（可从设置页随时切回）：

![经典按钮模式实录动图](docs/img/demo-classic-mode.webp)

**前台评论验证弹层实拍**——访客提交评论触发「请完成安全验证」滑块弹层，页顶同时出现引导提示：

![前台评论验证弹层](docs/img/comment-verify-popup.png)

**登录闸实拍**——登录提交触发人机验证弹层：

![登录闸验证弹层](docs/img/login-verify-popup.png)

**与 Paddysun Newsprint 主题深度适配**——Newsprint v1.2.0 站点前台「读者来信·投递凭单」评论表单原样渲染，插件在提交时接管人机验证：

![Newsprint 主题前台评论表单](docs/img/newsprint-comment-form.png)

## 兼容性

- **Paddysun Newsprint 主题（v1.2.0+）深度适配**：主题评论表单走 WP 核心 comments 区块渲染，插件经稳定的 `type=submit` 锚点（含堆叠回退）把验证容器注入原生提交行——主题侧模板与代码零改动。声明有证据支撑：对主题 v1.1.2 → v1.2.0 全量差集的源码级审计（templates / parts / theme.json 字节一致，钩子重叠逐一核对零冲突），并在运行 Newsprint v1.2.0 的复刻站真机通过「表单渲染 → 提交 → 落待审 → 回执」层验证；两侧在脚本层互补——主题评论表单脚本显式容忍第三方提交拦截（武装表单前复查 defaultPrevented），与本插件无按钮模式的 requestSubmit 自动续提交（监听链完整）配合无冲突。
- **主题矩阵**：Astra、GeneratePress 真机端到端验证（游客验证码弹层 → 滑块 → 落待审）；WP Armour 蜜罐零冲突共存。
- **验证边界如实说明**：人机验证「弹层/滑块」链需先配置所选驱动的凭据方可触发（无凭据环境按设计不触发）；Newsprint 适配的复刻站真机验证覆盖至「表单渲染 → 提交 → 落待审 → 回执」层；阿里云验证码新加坡（sgp）区域端点为静态推断口径。以上不表示所有主题与插件组合均已测试。

## 相关链接

- **完整更新日志**：[readme.txt](readme.txt)（WordPress 标准格式，随插件包分发，逐版本记录）
- **版本发布说明**：[docs/release/](docs/release/)（GitHub 侧版本发布说明；更早版本以 readme.txt 更新日志为准）
- **安装说明**：见顶部「下载与安装」——WP 后台「插件 → 安装插件 → 上传插件」选 zip 上传
- **作者**：[PaddySun](https://www.paddysun.top/)（paddysun.top）

## 许可证

GPL-2.0-or-later。
