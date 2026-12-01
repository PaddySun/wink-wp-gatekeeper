<?php
/**
 * 批 T2（0.9.9 轮批 4）· readme Newsprint 深度适配点名契约测试（2026-12-01）。
 *
 * 任务书（handover §2 T2）：readme.txt 增「Deep compatibility with the Paddysun
 * Newsprint theme (v1.2.0+)」声明——Description 段 + 独立 Compatibility 段两处；
 * 中文「深度适配」口径同步进 zh po。点名底气=T1 核验报告（先核验后点名，顺序
 * 已满足）：
 *   - docs/reports/ADAPT-NEWSPRINT-静态段-2026-12-01.md（§8 点名底气 9 条 +
 *     §6 兼容头对表）：1.1.2→1.2.0 全 delta 静态审计（templates/parts/theme.json
 *     逐字节零漂移；钩子交叠逐条判读零冲突）；
 *   - docs/reports/ADAPT-NEWSPRINT-B机主题升级与实测-2026-12-01.md（w72）：
 *     B 复刻站 Newsprint v1.2.0 真机——访客评论链验到「表单渲染→提交→直落
 *     待审→回执」层（M13/M14）；弹层/滑块链受无驱动凭据环境约束未触发
 *     （W-1=设计行为）——本段措辞不声称该层已验证。
 *
 * 中文口径面（i18n 全链）：插件头 Description 经 WP core get_plugin_data 走
 * 插件文本域翻译（readme 0.9.0 changelog 在案：zh 后台插件列表经翻译包零漂移）
 * =活翻译面——主文件头 Description 追加 Newsprint 句（英文原文），zh po 对应
 * 条目 msgstr 更新含「…与 Paddysun Newsprint 主题（v1.2.0+）深度适配…」；
 * po/mo/pot 产物随批走五命令产线再生成（make-pot / gen-po-from-catalog /
 * wk-mo --strict / verify-po-against-catalog / crossval-pomo）。
 *
 * 历史边界（房规）：0.9.4 changelog 里「Paddy Newsprint is deliberately
 * deferred (its own comment-UX overhaul is planned)」历史行不改写（changelog
 * 只增不改）；本批新增的 Compatibility 段=现状权威表述。
 *
 * @package WinkGatekeeper\Tests
 */

declare( strict_types=1 );

namespace WinkGatekeeper\Tests;

use PHPUnit\Framework\TestCase;

final class ReadmeNewsprintCompatTest extends TestCase {

	/**
	 * 插件头 Description 英文原文（主文件头 = po/pot msgid 同源字符串，追加
	 * Newsprint 句后的全文——批 T2 起的现行权威形态）。
	 */
	private const HEADER_DESCRIPTION_EN = 'It winks at real visitors and keeps its eyes open for bots — comment verification, login verification, and content filtering in one, with pluggable captcha and cloud moderation drivers. Deep compatibility with the Paddysun Newsprint theme (v1.2.0+).';

	/**
	 * Newsprint 点名关键句（Description 段英文句——关键词不可变，标点按房规）。
	 */
	private const NEWSPRINT_PHRASE = 'Deep compatibility with the Paddysun Newsprint theme (v1.2.0+)';

	/**
	 * 仓库根下相对路径源码读取（既有 source-scan 测试同形态）。
	 *
	 * @param string $rel 仓库根相对路径。
	 * @return string
	 */
	private static function src( string $rel ): string {
		$src = file_get_contents( dirname( __DIR__ ) . '/' . $rel );
		self::assertIsString( $src, "{$rel} 必须可读" );
		return (string) $src;
	}

	/**
	 * readme 段落切片（== Section == 标题之间）。
	 *
	 * @param string $readme 全文。
	 * @param string $start  起始段标题（含两侧 ==）。
	 * @param string $end    终止段标题（含两侧 ==）。
	 * @return string 起始段标题之后、终止段标题之前的正文。
	 */
	private static function section_between( string $readme, string $start, string $end ): string {
		$pos_start = strpos( $readme, $start );
		self::assertNotFalse( $pos_start, "readme 缺段标题：{$start}" );
		$pos_end = strpos( $readme, $end );
		self::assertNotFalse( $pos_end, "readme 缺段标题：{$end}" );
		self::assertGreaterThan( $pos_start, $pos_end, "段序异常：{$start} 应在 {$end} 之前" );
		$from   = $pos_start + strlen( $start );
		$slice  = substr( $readme, $from, $pos_end - $from );
		self::assertIsString( $slice );
		return (string) $slice;
	}

	/* ---------- 件 1 · readme 两处点名 ---------- */

	/**
	 * Description 段点名句：Deep compatibility with the Paddysun Newsprint
	 * theme (v1.2.0+) 原文在场（关键词不可变）。
	 */
	public function test_readme_description_section_carries_newsprint_sentence(): void {
		$readme = self::src( 'readme.txt' );
		$desc   = self::section_between( $readme, '== Description ==', '== Installation ==' );
		self::assertStringContainsString(
			self::NEWSPRINT_PHRASE,
			$desc,
			'批 T2：readme Description 段须携带 Newsprint 深度适配点名句（原文关键词不可变）'
		);
	}

	/**
	 * 独立 Compatibility 段：实体内容与 T1 证据严格对齐——①块主题点名（Newsprint
	 * + v1.2.0+）；②佐证面（全 delta 静态审计 + 复刻站真机）；③JS 互补面
	 * （主题显式兼容第三方 preventDefault＝defaultPrevented 复核 + 本插件
	 * requestSubmit 续提链）。段位在 FAQ 之后、Changelog 之前（readme 段序纪律）。
	 */
	public function test_readme_has_evidence_aligned_compatibility_section(): void {
		$readme = self::src( 'readme.txt' );
		$compat = self::section_between( $readme, '== Compatibility ==', '== Changelog ==' );

		// ① 块主题点名 + 版本下限。
		self::assertStringContainsString( 'Paddysun Newsprint', $compat, 'Compatibility 段须点名 Paddysun Newsprint 主题' );
		self::assertStringContainsString( '(v1.2.0+)', $compat, 'Compatibility 段须声明适配版本下限 v1.2.0+' );

		// ② 佐证面：静态 delta 审计 + 复刻站真机验证。
		self::assertStringContainsString( 'production-replica', $compat, 'Compatibility 段须携带真机佐证（B 复刻站 production-replica 面）' );
		self::assertStringContainsString( 'v1.1.2', $compat, 'Compatibility 段须携带静态 delta 审计面（1.1.2→1.2.0）' );

		// ③ JS 互补面：主题显式兼容第三方 preventDefault + 本插件续提链。
		self::assertStringContainsString( 'defaultPrevented', $compat, 'Compatibility 段须携带主题 JS 第三方 preventDefault 兼容面（comments-form.js 复核语义）' );
		self::assertStringContainsString( 'requestSubmit', $compat, 'Compatibility 段须携带本插件续提链面（gatekeeper.js requestSubmit 重入）' );
	}

	/**
	 * 段序纪律：Compatibility 为独立段，位于 FAQ 之后、Changelog 之前。
	 */
	public function test_compatibility_section_ordered_between_faq_and_changelog(): void {
		$readme      = self::src( 'readme.txt' );
		$pos_compat  = strpos( $readme, '== Compatibility ==' );
		$pos_faq     = strpos( $readme, '== Frequently Asked Questions ==' );
		$pos_change  = strpos( $readme, '== Changelog ==' );
		self::assertNotFalse( $pos_compat, '批 T2：readme 须有独立 == Compatibility == 段' );
		self::assertNotFalse( $pos_faq );
		self::assertNotFalse( $pos_change );
		self::assertGreaterThan( $pos_faq, $pos_compat, 'Compatibility 段须在 FAQ 之后' );
		self::assertLessThan( $pos_change, $pos_compat, 'Compatibility 段须在 Changelog 之前' );
	}

	/* ---------- 件 2 · 中文「深度适配」口径 i18n 全链 ---------- */

	/**
	 * 主文件头 Description：追加 Newsprint 句（英文原文，句号为行尾——
	 * WP get_plugin_data 翻译 msgid 同源字符串）。
	 */
	public function test_main_file_header_description_carries_newsprint_sentence(): void {
		$main = self::src( 'wink-wp-gatekeeper.php' );
		self::assertMatchesRegularExpression(
			'/^ \* Description:\s+.*' . preg_quote( self::NEWSPRINT_PHRASE, '/' ) . '\.$/m',
			$main,
			'批 T2：插件头 Description 须以 Newsprint 深度适配句收尾（英文原文；zh 口径走 po）'
		);
	}

	/**
	 * po⟷msgid/msgstr 配对解析（gen-po-from-catalog 不折行——单行 msgid 紧跟
	 * 单行 msgstr 形态；转义面同 wk-mo 解析器口径）。
	 *
	 * @param string $po po 全文。
	 * @return array<string,string> msgid => msgstr。
	 */
	private static function po_pairs( string $po ): array {
		$pairs   = array();
		$pending = null;
		foreach ( preg_split( '/\r\n|\r|\n/', $po ) as $line ) {
			if ( preg_match( '/^msgid "((?:[^"\\\\]|\\\\.)*)"$/', $line, $m ) ) {
				$pending = $m[1];
				continue;
			}
			if ( preg_match( '/^msgstr "((?:[^"\\\\]|\\\\.)*)"$/', $line, $m ) && null !== $pending ) {
				$pairs[ $pending ] = $m[1];
				$pending           = null;
			}
		}
		return $pairs;
	}

	/**
	 * zh po 头 Description 条目：msgid=新英文原文（与主文件头同源）+ msgstr
	 * 含「深度适配」中文口径（与 Paddysun Newsprint 主题（v1.2.0+）深度适配）。
	 */
	public function test_zh_po_header_description_translation_carries_deep_adaptation(): void {
		$po    = self::src( 'languages/wink-wp-gatekeeper-zh_CN.po' );
		$pairs = self::po_pairs( $po );
		self::assertArrayHasKey(
			self::HEADER_DESCRIPTION_EN,
			$pairs,
			'批 T2：zh po 须携带插件头 Description 条目且 msgid=新英文原文（WP get_plugin_data 翻译同源）'
		);
		$msgstr = $pairs[ self::HEADER_DESCRIPTION_EN ];
		self::assertStringContainsString( '深度适配', $msgstr, 'zh po 头 Description 译须含「深度适配」口径' );
		self::assertStringContainsString( 'Paddysun Newsprint 主题（v1.2.0+）', $msgstr, 'zh po 头 Description 译须含主题名+版本（全角括号中文口径）' );
	}

	/**
	 * pot 头 Description meta：make-pot 再生成后 msgid=新英文原文（翻译模板
	 * 与主文件头同步——其它语区译者的 pot 底稿面）。
	 */
	public function test_pot_description_meta_carries_newsprint_sentence(): void {
		$pot = self::src( 'languages/wink-wp-gatekeeper.pot' );
		self::assertStringContainsString(
			'msgid "' . self::HEADER_DESCRIPTION_EN . '"',
			$pot,
			'批 T2：pot 头 Description meta msgid 须=新英文原文（make-pot 五命令产线再生成）'
		);
	}
}
