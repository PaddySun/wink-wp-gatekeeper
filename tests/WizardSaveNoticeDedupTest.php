<?php
/**
 * 批 T3T4 · 向导保存提示条 ×2 去重 + 渲染位收敛契约测试（2026-12-01）。
 *
 * 根因（双源实证，详档 docs/reports/IMPL-T3T4-向导两修-2026-12-01.md）：
 *   ① ×2 重复——本插件设置页=add_options_page（Settings 菜单子页），WP 核心
 *      admin-header.php 尾部 `if ( 'options-general.php' === $parent_file )` 分支
 *      require options-head.php → 无条件 settings_errors()；批 FA-CACHE 加进
 *      render_wizard 的显式 settings_errors() 与之并存 = 同一 transient（键
 *      settings_errors）双渲染（settings_errors() 无 render-once 守卫——函数源码
 *      核实，唯一 guard=hide_on_update）。w70b-10 截图双绿条实锤。
 *   ② 条在隐藏面板——B 机实站存在外部 admin JS 搬移面，把 WP 原生 .notice/
 *      .settings-error 形态条搬插到页面首个 <h2>（=向导 panel-1 的 h2）之后
 *      （w70b-10 截图：双绿条落 panel-1 卡内 h2 与正文之间；同帧 .wk-notice 形态
 *      蓝条原位不动=搬移面只认 WP 原生 notice 类）。panel-1 在步 2/3/4 落地带
 *      hidden → 条随面板消失（w70「step=2 深链条在隐藏面板」+ w71-02「步 3 落地帧
 *      未见条」同源机制）。
 *
 * 修法（本件钉面）：
 *   吸收器 SettingsPage::absorb_wizard_save_notice() 挂 admin_notices（先于核心
 *   options-head settings_errors()——admin-header.php 固定顺序：do_action(
 *   'admin_notices' ) → parent_file 分支 require options-head.php）：仅向导形态 +
 *   settings-updated=true 回跳时读走核心 transient 入 stash 并 delete_transient
 *   （核心 settings_errors() 的 settings-updated 分支把 global 覆写为 get_transient()
 *   →已删→空→核心零渲染=×2 去重）；render_wizard 原位（wizard-head 后、stepper
 *   前、form 外）改 self::render_wizard_save_notice() 渲染 .wk-notice 形态条
 *   （notice_yellow_bar 单源、wp_kses_post 过滤）——搬移面不命中 .wk-notice
 *   （w70b-10 蓝条原位反证）→ 条恒在容器可见层、同一回跳恰一条。Tab 模式零触碰
 *   （吸收器 wizard 门禁——核心通道照旧，Tab② 落地面已证工作）。
 *
 * i18n：零新键——条文案=核心 transient 数据（保存时已本地化的「设置已保存」等），
 * 本件只承载形态渲染。
 *
 * 桩注记：Settings 命名空间 get_transient（可编程 store=WpOptionStub::$transients，
 * 缺键=false 同 WP 语义）/wp_kses_post（identity——单测无 kses 管线）为本件新增
 * （function_exists 守卫）；delete_transient 既有桩（AUDIT-FIX S4-F6 记录面）本件
 * 叠加清理 $transients store 同键（记录语义不变——吸收器行为钉的二次吸收断言承载）。
 *
 * @package WinkGatekeeper\Tests
 */

declare( strict_types=1 );

namespace WinkGatekeeper\Tests;

use PHPUnit\Framework\TestCase;
use WinkGatekeeper\Settings\SettingsPage;

final class WizardSaveNoticeDedupTest extends TestCase {

	protected function setUp(): void {
		WpOptionStub::reset();
		WpOptionStub::$transients = array();
		$_GET                     = array();
		$this->set_stash_state( array() );
	}

	protected function tearDown(): void {
		WpOptionStub::reset();
		WpOptionStub::$transients = array();
		$_GET                     = array();
		$this->set_stash_state( array() );
	}

	/* ===============================================================
	 * 零件（反射 stash 读写 / 渲染捕获）
	 * =============================================================== */

	/**
	 * 反射写/清 stash（私有静态——单请求内传递态，逐测自清理防跨测泄漏）。
	 *
	 * @param array<int, mixed> $value stash 值。
	 */
	private function set_stash_state( array $value ): void {
		$prop = new \ReflectionProperty( SettingsPage::class, 'wizard_notice_stash' );
		$prop->setValue( null, $value );
	}

	/**
	 * 反射读 stash。
	 *
	 * @return array<int, mixed> stash 值。
	 */
	private function read_stash_state(): array {
		$prop = new \ReflectionProperty( SettingsPage::class, 'wizard_notice_stash' );
		$value = $prop->getValue();
		return is_array( $value ) ? $value : array();
	}

	/**
	 * 反射调用私有渲染件并捕获输出。
	 *
	 * @return string 输出。
	 */
	private function render_notice(): string {
		$method = new \ReflectionMethod( SettingsPage::class, 'render_wizard_save_notice' );
		$method->setAccessible( true );
		ob_start();
		$method->invoke( null );
		return (string) ob_get_clean();
	}

	/**
	 * 核心保存成功条样本（options.php 落储形态——setting/code/message/type 四键）。
	 *
	 * @param string $type 类型。
	 * @param string $message 文案。
	 * @return array<string, string>。
	 */
	private static function err( string $type, string $message ): array {
		return array(
			'setting' => 'general',
			'code'    => 'settings_updated',
			'message' => $message,
			'type'    => $type,
		);
	}

	/* ===============================================================
	 * 吸收器行为钉（absorb_wizard_save_notice——stash + delete_transient）
	 * =============================================================== */

	public function test_absorb_stashes_and_deletes_transient_on_wizard_save_backjump(): void {
		$_GET = array(
			'page'             => SettingsPage::PAGE_SLUG,
			'wizard'           => '1',
			'step'             => '2',
			'settings-updated' => 'true',
		);
		$errors = array( self::err( 'success', 'Settings saved.' ) );
		WpOptionStub::$transients = array( 'settings_errors' => $errors );

		SettingsPage::absorb_wizard_save_notice();

		$this->assertSame( $errors, $this->read_stash_state(), '核心 transient 全量入 stash（单次渲染数据源）' );
		$this->assertSame(
			array( 'settings_errors' ),
			WpOptionStub::$deleted_transients,
			'核心 transient 恰删除一次（饥饿面：核心 options-head settings_errors() 的 settings-updated 分支 global:=get_transient()→空→零渲染=×2 去重机制）'
		);
	}

	public function test_absorb_second_pass_is_noop_after_consumption(): void {
		$_GET = array(
			'page'             => SettingsPage::PAGE_SLUG,
			'wizard'           => '1',
			'settings-updated' => 'true',
		);
		WpOptionStub::$transients = array( 'settings_errors' => array( self::err( 'success', 'Settings saved.' ) ) );

		SettingsPage::absorb_wizard_save_notice();
		SettingsPage::absorb_wizard_save_notice(); // 同请求二次触发（钩子幂等面）。

		$this->assertSame(
			array( 'settings_errors' ),
			WpOptionStub::$deleted_transients,
			'空储二次吸收零新增删除（delete 恰一次——不重不漏）'
		);
	}

	public function test_absorb_gates_tab_mode(): void {
		// Tab 模式：无 wizard=1 且 wizard_state=done（auto-open 不命中）+ 显式 tab 参数。
		WpOptionStub::set( SettingsPage::OPTION_WIZARD_STATE, 'done' );
		$_GET = array(
			'page'             => SettingsPage::PAGE_SLUG,
			'tab'              => 'overview',
			'settings-updated' => 'true',
		);
		WpOptionStub::$transients = array( 'settings_errors' => array( self::err( 'success', 'Settings saved.' ) ) );

		SettingsPage::absorb_wizard_save_notice();

		$this->assertSame( array(), $this->read_stash_state(), 'Tab 模式零吸收（核心通道照旧——Tab② 落地面已证工作）' );
		$this->assertSame( array(), WpOptionStub::$deleted_transients, 'Tab 模式零删除' );
	}

	public function test_absorb_gates_other_pages(): void {
		WpOptionStub::set( SettingsPage::OPTION_WIZARD_STATE, 'done' );
		$_GET = array(
			'page'             => 'some-other-plugin-page',
			'settings-updated' => 'true',
		);
		WpOptionStub::$transients = array( 'settings_errors' => array( self::err( 'success', 'Settings saved.' ) ) );

		SettingsPage::absorb_wizard_save_notice();

		$this->assertSame( array(), WpOptionStub::$deleted_transients, '他页零触碰（核心通道他页面照旧）' );
	}

	public function test_absorb_gates_non_save_backjump(): void {
		// 向导形态但无 settings-updated=true（普通深链/步进——零条现状）。
		$_GET = array(
			'page'   => SettingsPage::PAGE_SLUG,
			'wizard' => '1',
			'step'   => '3',
		);
		WpOptionStub::$transients = array( 'settings_errors' => array( self::err( 'success', 'Settings saved.' ) ) );

		SettingsPage::absorb_wizard_save_notice();

		$this->assertSame( array(), $this->read_stash_state(), '非保存回跳零 stash（条只语义=保存回执）' );
		$this->assertSame( array(), WpOptionStub::$deleted_transients, '非保存回跳零删除' );
	}

	public function test_absorb_empty_transient_is_noop(): void {
		$_GET = array(
			'page'             => SettingsPage::PAGE_SLUG,
			'wizard'           => '1',
			'settings-updated' => 'true',
		);
		// transient 缺失（并发消费/30s 过期形态）。
		SettingsPage::absorb_wizard_save_notice();

		$this->assertSame( array(), $this->read_stash_state(), '缺 transient 零 stash' );
		$this->assertSame( array(), WpOptionStub::$deleted_transients, '缺 transient 零删除' );
	}

	/* ===============================================================
	 * 渲染钉（render_wizard_save_notice——.wk-notice 形态、级别映射、单渲染面）
	 * =============================================================== */

	public function test_render_emits_single_notice_from_stash(): void {
		$this->set_stash_state( array( self::err( 'success', 'Settings saved.' ) ) );

		$out = $this->render_notice();

		$this->assertStringContainsString( 'wk-notice wk-notice--ok', $out, 'success→绿报平安形态（NOTICE_LEVEL_CLASSES 闭集）' );
		$this->assertStringContainsString( 'Settings saved.', $out, '文案=核心 transient 数据原样承载（零新 i18n 键）' );
		$this->assertSame(
			1,
			substr_count( $out, 'wk-notice wk-notice--ok' ),
			'同一回跳恰一条（单渲染面——×2 根因的渲染侧闭合）'
		);
	}

	public function test_render_maps_level_closure(): void {
		$this->set_stash_state(
			array(
				self::err( 'success', 'ok-word' ),
				self::err( 'error', 'danger-word' ),
				self::err( 'warning', 'warn-word' ),
				self::err( 'info', 'info-word' ),
				self::err( 'custom-unknown', 'fallback-word' ),
				self::err( 'updated', 'legacy-word' ),
			)
		);

		$out = $this->render_notice();

		$this->assertSame( 2, substr_count( $out, 'wk-notice--ok' ), 'success+updated（遗留别名）→ok 各一条=恰两处' );
		$this->assertSame( 1, substr_count( $out, 'wk-notice--danger' ), 'error→danger' );
		$this->assertSame( 2, substr_count( $out, 'wk-notice--warn' ), 'warning+闭集外回落（custom-unknown）→warn 各一条=恰两处' );
		$this->assertSame( 1, substr_count( $out, 'wk-notice--info' ), 'info→info' );
		$this->assertStringContainsString( 'legacy-word', $out, 'updated 遗留别名（core 5.3 前形态）照渲染' );
		$this->assertSame( 6, substr_count( $out, '<div class="wk-notice' ), '六条 stash 六条输出（1:1 单渲染——同错误不重复）' );
	}

	public function test_render_no_stash_emits_zero(): void {
		$this->assertSame( '', $this->render_notice(), '非保存回跳零条（「有话才出现」纪律）' );
	}

	public function test_render_skips_malformed_entries(): void {
		$this->set_stash_state(
			array(
				'not-an-array',
				array( 'message' => 'no-type-key' ),
				array( 'type' => 'success' ), // 无 message 键。
				array( 'type' => 'success', 'message' => 123 ), // 非串 message。
			)
		);

		$out = $this->render_notice();

		$this->assertStringContainsString( 'wk-notice--warn', $out, '无 type 键回落 warn 形态照渲染' );
		$this->assertSame( 1, substr_count( $out, '<div class="wk-notice' ), '非数组/缺 message/非串 message 三形态零渲染（防御面）' );
	}

	/* ===============================================================
	 * 接线钉（source-scan——Bootstrap::boot 挂 admin_notices）
	 * =============================================================== */

	public function test_bootstrap_boot_wires_absorber(): void {
		$src = file_get_contents( dirname( __DIR__ ) . '/includes/Bootstrap.php' );
		$this->assertNotFalse( $src, 'Bootstrap.php 可读' );

		$this->assertStringContainsString(
			"add_action( 'admin_notices', array( SettingsPage::class, 'absorb_wizard_save_notice' ) )",
			(string) $src,
			'吸收器必须挂 admin_notices（先于核心 options-head settings_errors()——admin-header.php 固定顺序）'
		);
	}
}
