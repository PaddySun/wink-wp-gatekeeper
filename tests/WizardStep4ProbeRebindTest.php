<?php
/**
 * 批 T3T4 · 向导步四死钮修复契约测试（2026-12-01）。
 *
 * 根因（w3-FIX 登记面 + 源码实况）：向导页四步面板同表单同屏渲染——步二凭据面
 * （data-wk-driver-face）与步四上岗确认单（render_wizard_checklist）对同一驱动各渲染
 * 一份 test_credential_btn，按钮/结果位 id 锚字面量同名（aliyun 对=wk-aliyun-test-
 * credentials/wk-aliyun-test-result；tencent 对=wk-tencent-test-credentials/wk-
 * tencent-test-result——PHP 渲染面重复 id 实体钉在下方 test_php_renders_duplicate_
 * probe_id_anchors_between_step2_and_step4）。admin-brand.js 探活绑定用 getElementById
 * 单 id 窄选择器=只挂 DOM 首份（步二份）；步四钮零 handler=死钮，点击零反馈（其结果
 * 若按旧全局 getElementById 回写也只会命中步二隐藏面）。W3-FIX·0.8.6 已修徽标侧
 * （data-wk-driver-key 属性选择器批量回写，W3FixW3F2Test 在案），按钮侧未修=本件。
 *
 * 修法（候选处方落实施=以源码实况为准）：querySelectorAll( '[id="…"]' )（属性选择器
 * 形态——querySelectorAll 对重复 id 返回全部匹配，与 getElementById 首份语义相反）+
 * forEach 全挂；每实例结果位改 closest( '.cred-test' ) 作用域内 querySelector 定位
 * （按钮与结果 span 同宿 test_credential_btn 输出的单个 p.cred-test——步四点击回写
 * 步四自己的结果位，步二同理；Tab 模式单实例场景行为逐位不变）。字段值读取保持
 * 单例输入 id（步四无输入面，同表单面板输入恒在场=读已落库值，语义正确）；徽标
 * 回写 wkProbeWriteBadges 批量命中面不动（W3-FIX 已修面）。资产版本缀不加（W6-C
 * 先例：随 0.9.9 链尾进位一次击穿——M5FixAssetVerTest 裸 WINK_GATEKEEPER_VERSION
 * 断言保持）。
 *
 * @package WinkGatekeeper\Tests
 */

declare( strict_types=1 );

namespace WinkGatekeeper\Tests;

use PHPUnit\Framework\TestCase;
use WinkGatekeeper\Settings\SettingsPage;

final class WizardStep4ProbeRebindTest extends TestCase {

	/**
	 * admin-brand.js 源读取。
	 *
	 * @return string 全文。
	 */
	private static function js_src(): string {
		$src = file_get_contents( dirname( __DIR__ ) . '/assets/js/admin-brand.js' );
		self::assertNotFalse( $src, 'admin-brand.js 可读' );
		return (string) $src;
	}

	/**
	 * 提取源码中具名方法体（花括号配平——OptionCacheVerifyTest::body_of 同款扫描法）。
	 *
	 * @param string $src    源码全文。
	 * @param string $method 方法名。
	 * @return string 方法体（含花括号）。
	 */
	private static function body_of( string $src, string $method ): string {
		$start = strpos( $src, 'function ' . $method );
		self::assertNotFalse( $start, "方法 {$method} 必须存在" );
		$open  = strpos( $src, '{', $start );
		$depth = 0;
		$len   = strlen( $src );
		for ( $i = $open; $i < $len; $i++ ) {
			if ( '{' === $src[ $i ] ) {
				++$depth;
			} elseif ( '}' === $src[ $i ] ) {
				--$depth;
				if ( 0 === $depth ) {
					return substr( $src, $open, $i - $open + 1 );
				}
			}
		}
		self::fail( "方法 {$method} 花括号未闭合——源码语法异常" );
	}

	/* ===============================================================
	 * PHP 渲染面：步二/步四重复 id 实体钉（根因登记面——修法必要性的源码自证）
	 * =============================================================== */

	public function test_php_renders_duplicate_probe_id_anchors_between_step2_and_step4(): void {
		$src = file_get_contents( dirname( __DIR__ ) . '/includes/settings/SettingsPage.php' );
		self::assertNotFalse( $src, 'SettingsPage.php 可读' );
		$checklist = self::body_of( (string) $src, 'render_wizard_checklist' );

		self::assertStringContainsString( 'id="wk-aliyun-test-credentials"', $checklist, '步四确认单渲染阿里测试钮（与步二凭据面同 id——重复 id 实体）' );
		self::assertStringContainsString( 'id="wk-tencent-test-credentials"', $checklist, '步四确认单渲染腾讯测试钮（与步二凭据面同 id——重复 id 实体）' );
		self::assertStringContainsString( 'id="wk-aliyun-test-result"', $checklist, '步四结果位同 id' );
		self::assertStringContainsString( 'id="wk-tencent-test-result"', $checklist, '步四结果位同 id' );
	}

	/* ===============================================================
	 * JS 绑定面：querySelectorAll + forEach 全挂钉（T4 本体）
	 * =============================================================== */

	public function test_aliyun_probe_button_binds_all_copies(): void {
		$js = self::js_src();

		self::assertStringContainsString(
			"querySelectorAll( '[id=\"wk-aliyun-test-credentials\"]' )",
			$js,
			'阿里探活钮=属性选择器全量命中（步二+步四两副本全挂——getElementById 首份语义退役）'
		);
		self::assertStringNotContainsString(
			"getElementById( 'wk-aliyun-test-credentials' )",
			$js,
			'窄选择器退役反钉（重复 id 场景只挂首份=T4 死钮根因面）'
		);
	}

	public function test_tencent_probe_button_binds_all_copies(): void {
		$js = self::js_src();

		self::assertStringContainsString(
			"querySelectorAll( '[id=\"wk-tencent-test-credentials\"]' )",
			$js,
			'腾讯探活钮=属性选择器全量命中（步二+步四两副本全挂）'
		);
		self::assertStringNotContainsString(
			"getElementById( 'wk-tencent-test-credentials' )",
			$js,
			'窄选择器退役反钉'
		);
	}

	public function test_result_span_resolves_per_instance_scope(): void {
		$js = self::js_src();

		self::assertSame(
			2,
			substr_count( $js, "closest( '.cred-test' )" ),
			'阿里+腾讯两块各一处 closest 作用域定位（每实例结果位=步四点击回写步四自己的结果 span，不再命中步二隐藏面）'
		);
	}

	/* ===============================================================
	 * 行为保持钉（重写不丢语义——端点/徽标回写/按钮态闭集）
	 * =============================================================== */

	public function test_rewrite_keeps_endpoints_and_badge_writeback(): void {
		$js = self::js_src();

		self::assertStringContainsString( 'wink_gatekeeper_test_credentials_aliyun', $js, '阿里端点 action 名保持' );
		self::assertStringContainsString( "'action', 'wink_gatekeeper_test_credentials' ", $js, '腾讯端点 action 名保持' );
		self::assertStringContainsString( "wkProbeWriteBadges( 'aliyun', data.state )", $js, '阿里五态徽标全量回写保持（W3-FIX 已修面不动）' );
		self::assertStringContainsString( "wkProbeWriteBadges( 'tencent', data.state )", $js, '腾讯五态徽标全量回写保持' );
		self::assertSame(
			5,
			substr_count( $js, 'aliFieldOrEmpty( ' ),
			'阿里字段值读取形态保持（定义+四字段读取=恰五处）'
		);
	}
}
