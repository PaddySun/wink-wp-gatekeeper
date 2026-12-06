<?php
/**
 * 设置清洗（04 §2 安全规则：按 schema 类型分派；纯 PHP，WP 函数不出现在此层）。
 *
 * - 规则表 rules() 为「点分路径 => 类型」平表，与 SettingsSchema::defaults() 叶子一一对应
 *   （双向一致性由 SanitizeTest 封口——加键漏改规则的故障模式被测试封死）；
 * - 文案键白名单从 Copywork::keys() 派生（单一来源，03 Tab⑤）；
 * - 未知键剥除并收集到 rejected 报告（点分路径列表）；
 * - clean() 返回 [clean, rejected]。
 *
 * @package WinkGatekeeper\Settings
 */

declare( strict_types=1 );

namespace WinkGatekeeper\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // 禁止直接访问（S2-F1 纵深加固——类文件直访零执行，守卫为纵深面）。
}

use WinkGatekeeper\Intercept\Copywork;

final class Sanitize {

	/**
	 * 休眠驱动键面前缀闭集（【S4-F7/A1-F8】幽灵驱动占位——写入路径增量拒收面）。
	 *
	 * @var string[]
	 */
	private const DORMANT_PREFIXES = array(
		'captcha.hcaptcha.',   // M4 验证码占位（未实装——registry 无条目/无驱动类/无 UI 字段）。
		'captcha.turnstile.',  // M4 验证码占位（同上）。
		'captcha.geetest.',    // M4 验证码占位（同上）。
		'review.cloud.moli.',  // M4 云审占位（同上；Tab③ future 段标签）。
	);

	/**
	 * 全量规则表：点分路径 => 清洗类型。
	 *
	 * 类型集：absint / int / float / bool / text / password / textarea / url / email / text_list。
	 * review.local.require_chinese 与 use_wp_keywords 沿用上游 0/1 整型语义（absint），不用 bool。
	 *
	 * @return array<string, string>
	 */
	public static function rules(): array {
		$rules = array(
			// 闸开关区（02 §2.7：闸子树形态统一 {enabled, render_mode}）。
			'gates.comment.enabled'                     => 'bool',
			'gates.comment.render_mode'                 => 'text',
			// 【v1.7·M3-IP 定稿 §8.1】P0-A 评论提交限流（wk_cm_ 桶阈值 30/h/IP；0=不限流）。
			'gates.comment.submit_rate_limit'           => 'absint',
			// 【M6·批F-b P1-5】评论同步链预算墙（秒；0=关——CommentGate::orchestrate 消费）。
			'gates.comment.chain_budget'                => 'absint',
			'gates.login.enabled'                       => 'bool',
			'gates.login.render_mode'                   => 'text',
			// C3：XML-RPC 登录一键加固开关（UI 为反选形态 hidden 1 / checkbox 0——勾选=关闭）。
			'gates.login.xmlrpc_login'                  => 'bool',
			// 【v1.4·R3/R4-G】注册/找回密码两闸键（schema v2 整树落位；消费面 R3 批次）。
			'gates.register.enabled'                    => 'bool',
			'gates.register.render_mode'                => 'text',
			'gates.lostpassword.enabled'                => 'bool',
			'gates.lostpassword.render_mode'            => 'text',

			// 验证码。
			'captcha.driver'                            => 'text',
			// 【W2·无按钮模式】提交触发形态白名单（captcha.submit_flow）：on_submit（默认）|
			// button（经典），非法值归 on_submit（Q2=①一刀切——新形态默认）。
			'captcha.submit_flow'                       => 'submit_flow',
			// M2 反馈2 T3：验证短缓存窗口（分钟，0=关）。
			'captcha.verify_cache_minutes'              => 'absint',
			// 【v1.5·DESIGN-C1 §3/02 §2.8 安全门 #1】test_mode 演练旁路开关（默认关；since 为
			// 内部键非 UI 字段——保存桥切换瞬间写 time()/清零，24h 懒过期读时校验消费）。
			'captcha.test_mode'                         => 'bool',
			'captcha.test_mode_since'                   => 'int',
			// 【v1.5·DESIGN-C1 §2.3】评分制驱动阈值（闸侧消费，min_score 型钳 0.1–1.0）；
			// 【§2.5】error 态处置枚举 block|pass_limited（非法值回落 block）。
			'captcha.min_score'                         => 'min_score',
			'captcha.error_policy'                      => 'error_policy',
			// 【v1.4·R2/R4-G】信用免验制六键（02 §3.3a；消费面 R2 批次）。
			'captcha.trust.enabled'                     => 'bool',
			'captcha.trust.min_approved'                => 'absint',
			'captcha.trust.ttl_minutes'                 => 'absint',
			'captcha.trust.credit_cache_minutes'        => 'absint',
			'captcha.trust.precheck_hourly_limit'       => 'absint',
			'captcha.trust.precheck_timeout_ms'         => 'absint',
			'captcha.tencent.app_id'                    => 'absint',
			'captcha.tencent.secret_id'                 => 'password', // CAM SecretId（TC3 签名，05 §1.1④）。FIX-α 2026-11-10：password 渲染（不回显）⇒ 须 password 型（空串保留旧值，03 §1 v1.3 敏感字段契约；M1 text 型致 Tab② 二次保存丢 SecretId）。
			'captcha.tencent.secret_key'                => 'password',
			'captcha.tencent.app_secret_key'            => 'password', // body 必填 AppSecretKey（L0 定论 2026-11-09）。
			'captcha.tencent.disaster_pass'             => 'disaster_pass', // allow|block 白名单（04 §2 v1.3）。
			'captcha.aliyun.access_key_id'              => 'password', // B3：password 渲染（不回显）⇒ password 型（P0-α 教训：空串保留旧值）。
			'captcha.aliyun.access_key_secret'          => 'password',
			'captcha.aliyun.scene_id'                   => 'text',
			'captcha.aliyun.prefix'                     => 'text',
			'captcha.aliyun.mode'                       => 'aliyun_mode', // 【v1.5·B3】embed|popup 白名单（非法值归 embed）。
			// 【W3·批C·N2】服务区域白名单（captcha.aliyun.region）：cn（默认）| sgp——非法值
			// 归 cn（region 消费面在渲染与双端联动，非法值必须闭集；submit_flow 同族新类型）。
			'captcha.aliyun.region'                     => 'aliyun_region',
			'captcha.hcaptcha.site_key'                 => 'text',
			'captcha.hcaptcha.secret_key'               => 'password',
			'captcha.turnstile.site_key'                => 'text',
			'captcha.turnstile.secret_key'              => 'password',
			'captcha.geetest.captcha_id'                => 'text',
			'captcha.geetest.captcha_key'               => 'password',
			// 【v1.4·R4-G】threshold→user_threshold 迁移；max_user_keys 删除；iprep_gate 新增。
			'captcha.login_adaptive.user_threshold'     => 'absint',
			'captcha.login_adaptive.window_minutes'     => 'absint',
			'captcha.login_adaptive.ip_threshold'       => 'absint',
			'captcha.login_adaptive.iprep_gate'         => 'bool',

			// 本地规则四闸（上游键名迁移）+ 送审拼接开关（F36，04 §2 v1.3）。
			'review.include_author_fields'              => 'bool',
			'review.local.min_length'                   => 'absint',
			'review.local.max_length'                   => 'absint',
			'review.local.require_chinese'              => 'absint',
			'review.local.custom_banned_words'          => 'textarea',
			'review.local.use_wp_keywords'              => 'absint',

			// 云审核。
			'review.cloud.enabled'                      => 'bool',
			'review.cloud.chain'                        => 'text_list',
			// 【M5·U4】两段式升级键（review.cloud 顶层——协议族基类行为；M5 定稿 §4）。
			'review.cloud.two_stage'                    => 'bool',
			'review.cloud.upgrade_model'                => 'text',
			'review.cloud.deepseek.api_key'             => 'password',
			'review.cloud.deepseek.base_url'            => 'url',
			'review.cloud.deepseek.model'               => 'text',
			'review.cloud.deepseek.timeout'             => 'absint',
			'review.cloud.deepseek.daily_quota'         => 'absint',
			'review.cloud.deepseek.fail_mode'           => 'text',
			'review.cloud.deepseek.system_prompt'       => 'textarea',
			'review.cloud.deepseek.min_confidence'      => 'float',
			'review.cloud.openai_custom.api_key'        => 'password',
			'review.cloud.openai_custom.base_url'       => 'url',
			'review.cloud.openai_custom.model'          => 'text',
			'review.cloud.openai_custom.timeout'        => 'absint',
			'review.cloud.openai_custom.daily_quota'    => 'absint',
			'review.cloud.openai_custom.fail_mode'      => 'text',
			'review.cloud.openai_custom.system_prompt'  => 'textarea',
			'review.cloud.openai_custom.min_confidence' => 'float',
			'review.cloud.moli.api_key'                 => 'password',
			'review.cloud.moli.base_url'                => 'url',
			'review.cloud.moli.model'                   => 'text',
			'review.cloud.moli.timeout'                 => 'absint',
			'review.cloud.moli.daily_quota'             => 'absint',
			'review.cloud.moli.fail_mode'               => 'text',
			'review.cloud.baidu.api_key'                => 'password',
			'review.cloud.baidu.secret_key'             => 'password',
			'review.cloud.baidu.timeout'                => 'absint',
			'review.cloud.baidu.daily_quota'            => 'absint',
			'review.cloud.baidu.fail_mode'              => 'text',
			'review.cloud.baidu.reject_types_to_review' => 'text', // 【0.9.10·批②】reject 待审化清单（逗号分隔主类型号，默认空=零行为变化）。
			'review.cloud.aliyun_green.access_key_id'     => 'password', // 【v1.5·B5】password 型（P0-α 教训：不回显+空串保留旧值）。
			'review.cloud.aliyun_green.access_key_secret' => 'password',
			'review.cloud.aliyun_green.timeout'            => 'absint',
			'review.cloud.aliyun_green.daily_quota'        => 'absint',
			'review.cloud.aliyun_green.fail_mode'           => 'text',
			'review.cloud.aliyun_green.service_nickname'   => 'text', // 【v1.5·B5】双 Service 分送键（05 §2.5）。
			'review.cloud.aliyun_green.service_comment'    => 'text',
			'review.cloud.aliyun_green.dual_dispatch'      => 'bool', // false = F36 拼接串兼容回退。
			'review.cloud.tencent_tms.secret_id'       => 'password', // FIX-α 同口径（password 渲染 ⇒ 空串保留），TMS 驱动 C4 实装。
			'review.cloud.tencent_tms.secret_key'      => 'password',
			'review.cloud.tencent_tms.biz_type'        => 'text', // C4：TMS 控制台策略编号（官方可选，不传走默认策略）。
			'review.cloud.tencent_tms.timeout'         => 'absint',
			'review.cloud.tencent_tms.daily_quota'     => 'absint',
			'review.cloud.tencent_tms.fail_mode'       => 'text',
			'review.cloud.tencent_tms.reject_score'    => 'absint', // C4：Block 直拒 Score 阈值（默认 80）。

			// 真实 IP 解析（D11）。
			'network.ip_source'                         => 'text',
			'network.trusted_proxies.cloudflare'        => 'bool',
			'network.trusted_proxies.edgeone'           => 'bool',
			'network.trusted_proxies.custom'            => 'textarea',
			'network.custom_header'                     => 'text',

			// IP 信誉与上报。
			'iprep.enabled'                             => 'bool',
			'iprep.driver'                              => 'text',
			// 【v1.4·R3】负缓存 TTL；【澄清A】超时键（R2/R3 合并裁决=驱动级一键）；fail_mode 作废删除。
			'iprep.negative_cache_minutes'              => 'absint',
			// 【I5·定稿 §7 判定层】站长手动白名单（textarea 每行一个 IP/CIDR——Tab④ 分区①）。
			'iprep.whitelist'                           => 'textarea',
			'iprep.abuseipdb.api_key'                   => 'password',
			'iprep.abuseipdb.suspect_score'             => 'absint',
			'iprep.abuseipdb.malicious_score'           => 'absint',
			'iprep.abuseipdb.cache_minutes'            => 'absint',
			// 【v1.7·M3-IP 定稿 §3.1 步 4】软顶（当日查询 ≥soft_quota → fail 不外呼——从严例外）。
			'iprep.abuseipdb.soft_quota'               => 'absint',
			'iprep.abuseipdb.daily_quota'               => 'absint',
			'iprep.abuseipdb.timeout'                   => 'absint',
			'iprep.report.enabled'                      => 'bool',
			// 【I3·定稿 §4.2】触发面键集：T1/T2 既有 + T3/T4 两新键 + 各阈值子键（T3 沿用
			// LoginCounters 10 不单设）；ip_reject 废弃键不再白名单（保存即剥除——存量经
			// migrate_fields 幂等清理）。
			'iprep.report.triggers.captcha_failed'      => 'bool',
			'iprep.report.triggers.review_reject'       => 'bool',
			'iprep.report.triggers.login_attempts'      => 'bool',
			'iprep.report.triggers.local_rules_fail'    => 'bool',
			'iprep.report.triggers.review_reject_threshold'    => 'absint',
			'iprep.report.triggers.local_rules_fail_threshold' => 'absint',
			'iprep.report.cooldown_minutes'             => 'absint',
			'iprep.report.hourly_limit'                 => 'absint',
			// 【I3·定稿 §4.3】report 独立日顶（分桶不占 check 4750 池）。
			'iprep.report.daily_cap'                    => 'absint',
			'iprep.report.category'                     => 'absint',
			// 【I3·定稿 §4.5】每面类目覆盖键（0=该面默认类目）+ Comment 自定义覆盖键
			// （空=默认英文短语；占位符渲染/255 截断在服务面）。
			'iprep.report.category_captcha_failed'      => 'absint',
			'iprep.report.category_review_reject'       => 'absint',
			'iprep.report.category_login_attempts'      => 'absint',
			'iprep.report.category_local_rules_fail'    => 'absint',
			'iprep.report.comment_captcha_failed'       => 'text',
			'iprep.report.comment_review_reject'        => 'text',
			'iprep.report.comment_login_attempts'       => 'text',
			'iprep.report.comment_local_rules_fail'     => 'text',

			// 拦截留档（F37/D15，04 §2 v1.3）。
			'intercept.archive_spam'                    => 'bool',

			// 【P1-4·S3-F2】拦截留档容量日帽（0=不装配=不限量现行语义）。
			'intercept.archive_daily_ip_cap'            => 'absint',
			'intercept.archive_daily_total_cap'         => 'absint',

			// 【M5·U1】「网站」字段两独立开关（Tab⑧ 卡一；定稿 §1/§0.1——完全独立语义）。
			'comments.site_field.enabled'               => 'bool',
			'comments.site_link.enabled'                => 'bool',

			// 【M5·U2】头像国内镜像（Tab⑧ 卡二；定稿 §2）——source 白名单枚举（非法归
			// official=fail-safe 零改写）；custom_base url 型（https 前缀+/avatar/ 尾在
			// AvatarSources::custom_base_valid 消费侧校验，非法=不镜像）。
			'avatar.source'                             => 'avatar_source',
			'avatar.custom_base'                        => 'url',

			// 【M5·U5】网址核查（Tab③ 分区；M5 定稿 §5——profile 三档白名单非法归保守）。
			'url_audit.enabled'                         => 'bool',
			'url_audit.profile'                         => 'url_audit_profile',
			'url_audit.bocha.enabled'                   => 'bool',
			'url_audit.bocha.api_key'                   => 'password',
			'url_audit.batch_quota'                     => 'absint',
			'url_audit.incr_quota'                      => 'absint',
			'url_audit.robots_comply'                   => 'bool',
			// 【M5 修复批·D2】判定凭证来源四键（schema url_audit.provider 子树同批——
			// schema↔rules 双向一致性由 SanitizeTest 封口，加键必须同时加规则）。
			'url_audit.provider.mode'                   => 'url_audit_provider_mode',
			// 【M6·批B·B-2】搜索源二枚举（bocha 默认|deepseek——非法值归 bocha fail-safe）。
			'url_audit.search_source'                   => 'url_audit_search_source',
			'url_audit.provider.api_key'                => 'password',
			'url_audit.provider.base_url'               => 'url',
			'url_audit.provider.model'                  => 'text',
			// 【M6·批D·D-1】网页抓取服务商三态+抓取专用 Key+fetch 成功次日配额（§4 C-1）。
			'url_audit.fetcher.mode'                    => 'url_audit_fetcher_mode',
			'url_audit.fetcher.api_key'                 => 'password',
			'url_audit.fetch_daily_cap'                 => 'absint',

			// 统计 / 品牌 / 共存 / 卸载。
			'stats.enabled'                             => 'bool',
			'stats.pass_sampling'                       => 'bool',
			'stats.capacity_notice'                     => 'bool',
			// 【v1.4·R4 §D.4】错误事件 meta.raw 快照开关 + 截断字节（钳 128-2048）。
			'stats.raw_capture'                         => 'bool',
			'stats.raw_max_bytes'                       => 'raw_bytes',
			// 【O3 §五】仪表盘统计卡片开关（默认 true——wfConfig.php:124 同款键位思路）。
			'stats.dashboard_widget_enabled'                  => 'bool',
			'brand.contact_email'                       => 'email',
			'coexist.hcaptcha_yield_comment'            => 'bool',
			'coexist.hcaptcha_yield_login'              => 'bool',
		);

		// 文案键白名单：从 Copywork::keys() 单一来源派生（03 Tab⑤）。
		foreach ( Copywork::keys() as $key ) {
			$rules[ 'copy.messages.' . $key ] = 'textarea';
			$rules[ 'copy.titles.' . $key ]   = 'text';
		}

		// 【v1.5·B1】die_page 站长自定义拦截页文案键（Copywork::custom_defaults() 同源——
		// 加键漏改白名单的故障模式由 schema↔rules 双向一致性测试封死）。
		foreach ( Copywork::custom_defaults() as $custom_key => $unused ) {
			$rules[ 'copy.' . $custom_key ] = ( 'die_page_message' === $custom_key ) ? 'textarea' : 'text';
		}

		return $rules;
	}

	/**
	 * 清洗整棵输入树：已知键按类型分派，未知键剥除并收集到 rejected（点分路径列表）。
	 *
	 * 【S4-F7/A1-F8】休眠驱动键增量拒收：无实装驱动的键面不收提交增量（is_dormant()
	 * 闭集——剥除入 rejected 报告，与未知键同通道可观测）；存量值保留不删
	 * （SettingsPage::sanitize 保存桥 merge_submitted stored-first——零数据损失红线）；
	 * READ 路径（merge_defaults/渲染）与 rules() 键集不动——schema↔rules 双向一致性
	 * 契约不破坏。实装批随驱动落地时从休眠清单摘除即恢复常态写入。
	 *
	 * @param mixed $input 用户提交的设置数组（非数组输入返回空结果）。
	 * @return array{0: array<string, mixed>, 1: string[]} [clean, rejected]
	 */
	public static function clean( $input ): array {
		if ( ! is_array( $input ) ) {
			return array( array(), array() );
		}

		$rejected = array();
		$clean    = self::clean_node( $input, '', $rejected );
		return array( $clean, $rejected );
	}

	/**
	 * 休眠驱动键面判定（【S4-F7/A1-F8】闭集——AUDIT-INDEP-2026-11 实锤的四驱动占位）：
	 * hcaptcha/turnstile/geetest（M4 验证码占位）+ moli（M4 云审占位，Tab③ future 段
	 * 标签）——registry 无对应条目/无驱动类/无 UI 字段，凭据可存零消费=误导面 + 未来
	 * 同 id 驱动实装时读到陈旧值。前缀闭集形态（子树整体休眠，新增键无需扩清单）。
	 *
	 * @param string $path 点分路径。
	 * @return bool
	 */
	public static function is_dormant( string $path ): bool {
		foreach ( self::DORMANT_PREFIXES as $prefix ) {
			if ( 0 === strpos( $path, $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * 单值清洗（类型分派入口，便于复用与测试）。
	 *
	 * @param mixed  $value 原始值。
	 * @param string $type  规则类型。
	 * @return mixed
	 */
	public static function clean_value( $value, string $type ) {
		switch ( $type ) {
			case 'absint':
				return is_scalar( $value ) ? abs( (int) $value ) : 0;
			case 'int':
				return is_scalar( $value ) ? (int) $value : 0;
			case 'float':
				return is_scalar( $value ) ? (float) $value : 0.0;
			case 'bool':
				return is_scalar( $value ) ? (bool) filter_var( $value, FILTER_VALIDATE_BOOLEAN ) : false;
			case 'text':
			case 'url':
				return self::to_text( $value );
			case 'password':
				return self::to_text( $value );
			case 'textarea':
				return self::to_textarea( $value );
			case 'email':
				$email = self::to_text( $value );
				return ( '' !== $email && false !== filter_var( $email, FILTER_VALIDATE_EMAIL ) ) ? $email : '';
			case 'disaster_pass':
				// 白名单枚举（04 §2 captcha.tencent.disaster_pass）：非 block 一律归 allow（默认档）。
				return ( is_scalar( $value ) && 'block' === (string) $value ) ? 'block' : 'allow';
			case 'aliyun_mode':
				// 【v1.5·B3】【W3·批C·N3 平移注】白名单枚举（04 §2 captcha.aliyun.mode）：
				// embed | popup——非法值归 embed（fail-safe；出厂默认已平移 popup——平移
				// 语义在 SettingsSchema::migrate_fields，本白名单只管闭集归一不动默认面）。
				return ( is_scalar( $value ) && 'popup' === (string) $value ) ? 'popup' : 'embed';
			case 'aliyun_region':
				// 【W3·批C·N2】服务区域白名单（captcha.aliyun.region）：cn（默认）| sgp，
				// 非法值归 cn（fail-safe——cn=现行端点行为保底；sgp 档静态推断 R7）。
				return ( is_scalar( $value ) && 'sgp' === (string) $value ) ? 'sgp' : 'cn';
			case 'submit_flow':
				// 【W2·无按钮模式】提交触发形态白名单（captcha.submit_flow）：on_submit（默认，
				// Q2=①一刀切）| button（经典），非法值归 on_submit。
				return ( is_scalar( $value ) && 'button' === (string) $value ) ? 'button' : 'on_submit';
			case 'min_score':
				// 【v1.5·C1】评分制阈值钳制（04 §2 captcha.min_score：数值钳 0.1–1.0；
				// 02 §2.1 max(0.1, min(1.0, ·))——非标量/非法值归默认 0.5）。
				return is_numeric( $value ) ? max( 0.1, min( 1.0, (float) $value ) ) : 0.5;
			case 'error_policy':
				// 【v1.5·C1】error 态处置枚举（04 §2 captcha.error_policy）：block|pass_limited，
				// 非法值回落 block（fail-closed）。
				return ( is_scalar( $value ) && 'pass_limited' === (string) $value ) ? 'pass_limited' : 'block';
			case 'avatar_source':
				// 【M5·U2】头像源五枚举（M5 定稿 §2）：official/cravatar/weavatar/sepcc/custom，
				// 非法值归 official（fail-safe——改写面全关=WP 官方源现行行为零变化）。
				return \WinkGatekeeper\Site\AvatarSources::normalize( $value );
			case 'url_audit_profile':
				// 【M5·U5】处置档位三枚举（M5 定稿 §5）：conservative/balanced/aggressive，
				// 非法值归 conservative（fail-safe——只放大严）。
				return ( is_scalar( $value ) && in_array( (string) $value, array( 'conservative', 'balanced', 'aggressive' ), true ) ) ? (string) $value : 'conservative';
			case 'url_audit_provider_mode':
				// 【M5 修复批·D2】网址核查判定凭证来源二枚举：inherit（回落云审 DeepSeek
				// 凭证，默认）| custom（独立凭证），非法值归 inherit（fail-safe——回落是
				// 零新增配置的出厂语义，独立凭证须站长显式选择才生效）。
				return ( is_scalar( $value ) && 'custom' === (string) $value ) ? 'custom' : 'inherit';
			case 'url_audit_search_source':
				// 【M6·批B·B-2】网址核查搜索源二枚举：bocha（默认——零成本路径，K3 现款）|
				// deepseek（N2 可选加做——按成功次计费），非法值归 bocha（fail-safe——
				// 出厂语义零行为变化，切换付费源须站长显式选择）。
				return ( is_scalar( $value ) && 'deepseek' === (string) $value ) ? 'deepseek' : 'bocha';
			case 'url_audit_fetcher_mode':
				// 【M6·批D·D-1】网页抓取服务商三枚举（N1）：inherit（默认——跟随云端审核）|
				// self（本站直接打开，免费）| deepseek（DeepSeek 网页抓取，按次计费），非法值
				// 归 inherit（fail-safe——出厂语义零行为变化，付费路径须站长显式选择）。
				return ( is_scalar( $value ) && in_array( (string) $value, array( 'self', 'deepseek' ), true ) ) ? (string) $value : 'inherit';
			case 'raw_bytes':
				// 【v1.4·R4】raw 截断字节（stats.raw_max_bytes）：absint 后钳 128-2048（04 §3 截断/体量行）。
				return max( 128, min( 2048, is_scalar( $value ) ? abs( (int) $value ) : 512 ) );
			case 'text_list':
				if ( ! is_array( $value ) ) {
					return array();
				}
				$list = array();
				foreach ( $value as $entry ) {
					if ( is_scalar( $entry ) ) {
						$text = self::to_text( $entry );
						if ( '' !== $text ) {
							// C4：空项剔除（chain 复选框 hidden 伴随域形态——未勾选提交 ['']，
							// 勾选提交 ['','tencent_tms']，链表只留有效驱动 id）。
							$list[] = $text;
						}
					}
				}
				return $list;
			default:
				throw new \InvalidArgumentException( '未知清洗类型：' . $type );
		}
	}

	/**
	 * @param array<string, mixed> $node     当前子树。
	 * @param string               $prefix   点分路径前缀。
	 * @param string[]             $rejected 收集剥除报告（引用）。
	 * @return array<string, mixed>
	 */
	private static function clean_node( array $node, string $prefix, array &$rejected ): array {
		$rules = self::rules();
		$clean = array();

		foreach ( $node as $key => $value ) {
			$path = ( '' === $prefix ) ? (string) $key : $prefix . '.' . $key;

			if ( isset( $rules[ $path ] ) ) {
				// 【S4-F7/A1-F8】休眠驱动键增量拒收：剥除入 rejected 报告（与未知键同通道
				// 可观测）——存量值由保存桥 stored-first 保留（零数据损失）。
				if ( self::is_dormant( $path ) ) {
					$rejected[] = $path;
					continue;
				}
				// 叶子规则：按类型分派。非数组值交给 clean_value 归一（数组→类型默认值）。
				if ( is_array( $value ) && 'text_list' !== $rules[ $path ] ) {
					$clean[ $key ] = self::clean_value( null, $rules[ $path ] );
				} else {
					$clean[ $key ] = self::clean_value( $value, $rules[ $path ] );
				}
				continue;
			}

			if ( is_array( $value ) ) {
				// 中间节点：继续下钻（空数组天然产出空子树）。
				$clean[ $key ] = self::clean_node( $value, $path, $rejected );
				continue;
			}

			// 既无规则又不是可下钻数组：未知键，剥除并报告。
			$rejected[] = $path;
		}

		return $clean;
	}

	/**
	 * 单行文本：去标签、换行折叠为空格、压缩连续空白、去首尾（对应 WP sanitize_text_field 语义的纯 PHP 实现）。
	 *
	 * @param mixed $value
	 * @return string
	 */
	private static function to_text( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$text = strip_tags( (string) $value );
		$text = str_replace( array( "\r", "\n", "\t" ), ' ', $text );
		$text = preg_replace( '/ {2,}/', ' ', $text );
		return trim( (string) $text );
	}

	/**
	 * 多行文本：去标签、统一换行符、保留换行（对应 sanitize_textarea_field 语义）。
	 *
	 * @param mixed $value
	 * @return string
	 */
	private static function to_textarea( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$text = strip_tags( (string) $value );
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
		return trim( $text );
	}
}
