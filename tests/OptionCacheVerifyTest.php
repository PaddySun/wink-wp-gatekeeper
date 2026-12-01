<?php
/**
 * 批 FA-CACHE · option 写后 verify-read 兜底 + 向导保存反馈契约测试（2026-11-29）。
 *
 * 背景（w69 定性，统筹档案 docs/reports/FEEDBACK-W68-1-2026-11-28.md 终态节）：用户
 * 生产站（WP 7.1.5 + Redis Object Cache 3.0.2 active）B 机重放实锤「update_option 写库
 * 成功但对象缓存失效未生效」——Redis 键 TTL -1 持旧值，get_option 永远回旧值，界面
 * 显示旧值=「保存无效」假象；CLI 手动 wp_cache_delete 后自愈。附带实锤：向导模式
 * 不渲染任何保存提示（render_wizard 无 settings_errors——「无反应感」另一半）。
 *
 * 契约钉面（施工图两件）：
 *   件1 OptionCacheVerify——挂点钉（mount 注册 update_option_{OPTION_NAME} 动态 action，
 *       双参签名）、verify 健康路径（读回==新值→零 delete 零日志）、不符路径（恰好两次
 *       wp_cache_delete【OPTION_NAME/options + alloptions/options】→重读一致→无日志）、
 *       双重失败路径（重读仍旧→error_log 恰一次）、md5 口径键序敏感对（同内容异键序=
 *       不符→走清理，语义如实钉）、Bootstrap::boot mount 接线钉（source-scan）。
 *   件2 向导反馈钉——render_wizard 输出含 settings_errors() 调用（source-scan；位置=
 *       容器页头区、form 外上方）。
 *       【批 T3T4 翻钉注记 2026-12-01】该钉已翻转为去重渲染件钉
 *       test_render_wizard_renders_dedup_notice_above_form（WP 原生 settings_errors()
 *       调用退役——w70 实锤 ×2 双渲染根因面，翻钉理由见钉位注记；
 *       WizardSaveNoticeDedupTest 承载吸收器/渲染新契约）。
 *
 * 桩注记：WinkGatekeeper\Stats 命名空间 get_option/wp_cache_delete/error_log 三桩由
 * tests/bootstrap.php 承载（批 FA-CACHE 新增——M6ADriverMeteringTest 族同款
 * $GLOBALS['wk_stats_option_store']/['wk_stats_calls'] 同键互操作；get_option 叠加
 * wk_stats_option_cache 失真覆盖层=「对象缓存持旧值」w69 形态模拟，既有测试零播种
 * =行为逐位不变）。add_action 桩为本件新增（挂载记录面）——W6CUsagePerRequestTest
 * 同款 wk_w6c_usage_actions 记录形态保真（hook/callback 逐字一致，先后加载互操作），
 * 另记全规格（priority/accepted_args）入 wk_stats_calls['add_action'] 供挂点契约钉。
 *
 * @package WinkGatekeeper\Tests
 */

declare( strict_types=1 );

namespace WinkGatekeeper\Stats {

	$GLOBALS['wk_stats_option_store']         = $GLOBALS['wk_stats_option_store'] ?? array();
	$GLOBALS['wk_stats_calls']                = $GLOBALS['wk_stats_calls'] ?? array( 'update' => array(), 'error_log' => array(), 'get' => array() );
	$GLOBALS['wk_stats_option_cache']         = array();
	$GLOBALS['wk_stats_cache_delete_ignored'] = false;
	$GLOBALS['wk_w6c_usage_actions']          = array();

	if ( ! function_exists( 'WinkGatekeeper\Stats\add_action' ) ) {
		/**
		 * add_action 命名空间桩（批 FA-CACHE mount 挂载记录面——W6CUsagePerRequestTest
		 * wk_w6c_usage_actions 记录形态逐字保真 + 本件全规格记录位）。
		 *
		 * @param string   $hook_name    钩子名。
		 * @param callable $callback     回调。
		 * @param int      $priority     优先级。
		 * @param int      $accepted_args 参数数。
		 * @return bool
		 */
		function add_action( string $hook_name, $callback, int $priority = 10, int $accepted_args = 1 ): bool {
			$GLOBALS['wk_w6c_usage_actions'][] = array(
				'hook'     => $hook_name,
				'callback' => $callback,
			);
			$GLOBALS['wk_stats_calls']['add_action'][] = array(
				'hook'          => $hook_name,
				'callback'      => $callback,
				'priority'      => $priority,
				'accepted_args' => $accepted_args,
			);
			return true;
		}
	}
}

namespace WinkGatekeeper\Tests {

	use PHPUnit\Framework\TestCase;
	use WinkGatekeeper\Settings\SettingsPage;
	use WinkGatekeeper\Stats\OptionCacheVerify;

	final class OptionCacheVerifyTest extends TestCase {

		protected function setUp(): void {
			$GLOBALS['wk_stats_option_store']         = array();
			$GLOBALS['wk_stats_calls']                = array(
				'update'      => array(),
				'error_log'   => array(),
				'get'         => array(),
				'add_action'  => array(),
				'cache_delete' => array(),
			);
			$GLOBALS['wk_stats_option_cache']         = array();
			$GLOBALS['wk_stats_cache_delete_ignored'] = false;
		}

		/**
		 * 提取源码中具名方法体（花括号配平——BootstrapAssemblyContractTest::methodBody 同款扫描法）。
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

		private static function bootstrap_src(): string {
			$src = file_get_contents( dirname( __DIR__ ) . '/includes/Bootstrap.php' );
			self::assertNotFalse( $src, 'Bootstrap.php 可读' );
			return (string) $src;
		}

		private static function settings_page_src(): string {
			$src = file_get_contents( dirname( __DIR__ ) . '/includes/settings/SettingsPage.php' );
			self::assertNotFalse( $src, 'SettingsPage.php 可读' );
			return (string) $src;
		}

		/* ===============================================================
		 * 件1 · 挂点钉（mount → update_option_{OPTION_NAME} 动态 action）
		 * =============================================================== */

		public function test_mount_pins_update_option_dynamic_hook(): void {
			OptionCacheVerify::mount();

			$this->assertCount( 1, $GLOBALS['wk_stats_calls']['add_action'], 'mount 恰注册一枚钩子' );
			$spec = $GLOBALS['wk_stats_calls']['add_action'][0];
			$this->assertSame(
				'update_option_' . SettingsPage::OPTION_NAME,
				$spec['hook'],
				'挂点=WP 核心 update_option_{option_name} 动态 action（update_option 成功路径完成自身缓存清理之后触发）'
			);
			$this->assertSame( array( OptionCacheVerify::class, 'verify' ), $spec['callback'], '回调=verify 静态数组形态' );
			$this->assertSame( 10, $spec['priority'], '默认优先级' );
			$this->assertSame( 2, $spec['accepted_args'], '双参挂载——核心回调签名 ($old_value, $new_value)' );
		}

		/* ===============================================================
		 * 件1 · verify 行为钉（健康 / 不符自愈 / 双重失败 / 键序敏感）
		 * =============================================================== */

		public function test_verify_healthy_path_zero_side_effects(): void {
			$new_value = array(
				'captcha' => array( 'driver' => 'aliyun' ),
				'gates'   => array( 'comment' => array( 'enabled' => true ) ),
			);
			// 读回=DB 落盘值（update_option 写库成功→get_option 读回同序同值——健康形态）。
			$GLOBALS['wk_stats_option_store'][ SettingsPage::OPTION_NAME ] = $new_value;

			OptionCacheVerify::verify( array( 'captcha' => array( 'driver' => 'tencent' ) ), $new_value );

			$this->assertSame( array(), $GLOBALS['wk_stats_calls']['cache_delete'], '健康路径零 delete（核心缓存失效已生效）' );
			$this->assertSame( array(), $GLOBALS['wk_stats_calls']['error_log'], '健康路径零观测行' );
			$this->assertSame(
				array( SettingsPage::OPTION_NAME ),
				$GLOBALS['wk_stats_calls']['get'],
				'健康路径成本=恰一次 get_option（低频保存面零负担）'
			);
		}

		public function test_verify_stale_cache_double_invalidation_heals(): void {
			$new_value = array( 'captcha' => array( 'driver' => 'aliyun' ) );
			$GLOBALS['wk_stats_option_store'][ SettingsPage::OPTION_NAME ] = $new_value;
			// 缓存覆盖层持旧值=「update_option 写库成功但对象缓存失效未生效」w69 形态。
			$GLOBALS['wk_stats_option_cache'][ SettingsPage::OPTION_NAME ] = array( 'captcha' => array( 'driver' => 'tencent' ) );

			OptionCacheVerify::verify( array( 'captcha' => array( 'driver' => 'tencent' ) ), $new_value );

			$this->assertSame(
				array(
					array( 'key' => SettingsPage::OPTION_NAME, 'group' => 'options' ),
					array( 'key' => 'alloptions', 'group' => 'options' ),
				),
				$GLOBALS['wk_stats_calls']['cache_delete'],
				'不符→恰好两次清理且同键序：主 option 键 + alloptions 聚合键（与核心 update_option 自身清理同款双键口径）'
			);
			$this->assertSame(
				array( SettingsPage::OPTION_NAME, SettingsPage::OPTION_NAME ),
				$GLOBALS['wk_stats_calls']['get'],
				'首读 + 清理后重读=恰两次 get_option'
			);
			$this->assertSame( array(), $GLOBALS['wk_stats_calls']['error_log'], '重读一致→无观测行（自愈面）' );
		}

		public function test_verify_double_failure_logs_single_observation(): void {
			$new_value = array( 'captcha' => array( 'driver' => 'aliyun' ) );
			$GLOBALS['wk_stats_option_store'][ SettingsPage::OPTION_NAME ] = $new_value;
			$GLOBALS['wk_stats_option_cache'][ SettingsPage::OPTION_NAME ] = array( 'captcha' => array( 'driver' => 'tencent' ) );
			// drop-in 级故障：删除被对象缓存无视（三重失败形态——残余风险登记面）。
			$GLOBALS['wk_stats_cache_delete_ignored'] = true;

			OptionCacheVerify::verify( array(), $new_value );

			$this->assertCount( 2, $GLOBALS['wk_stats_calls']['cache_delete'], '双重失败仍恰两次清理（不多不少）' );
			$this->assertSame(
				array( '[wink-gatekeeper] option cache stale after double invalidation' ),
				$GLOBALS['wk_stats_calls']['error_log'],
				'重读仍旧→error_log 恰一行单语观测（三重失败=drop-in 级故障非插件可救）'
			);
		}

		public function test_verify_md5_semantics_key_order_mismatch_walks_cleanup(): void {
			$new_value = array( 'a' => 1, 'b' => 2 );
			$GLOBALS['wk_stats_option_store'][ SettingsPage::OPTION_NAME ] = $new_value;
			// 同内容异键序（== 全等但 serialize 键序不同）——md5 口径判不符。
			$GLOBALS['wk_stats_option_cache'][ SettingsPage::OPTION_NAME ] = array( 'b' => 2, 'a' => 1 );

			OptionCacheVerify::verify( array(), $new_value );

			$this->assertCount( 2, $GLOBALS['wk_stats_calls']['cache_delete'], '同内容异键序=md5 口径不符→走清理（键序敏感语义如实钉）' );
			$this->assertSame( array(), $GLOBALS['wk_stats_calls']['error_log'], '清理后重读=store 同序值→一致→无观测行' );
		}

		/* ===============================================================
		 * 件1 · Bootstrap::boot mount 接线钉（source-scan）
		 * =============================================================== */

		public function test_bootstrap_boot_wires_option_cache_verify_mount(): void {
			$boot = self::body_of( self::bootstrap_src(), 'boot' );

			$this->assertStringContainsString(
				'OptionCacheVerify::mount()',
				$boot,
				'Bootstrap::boot 必须接线 mount()——恒挂不限 admin（wpeval/CLI 写路径同样覆盖）'
			);
		}

		/* ===============================================================
		 * 件2 · 向导模式保存反馈钉（source-scan）
		 * 【批 T3T4 翻钉注记 2026-12-01】原钉 test_render_wizard_calls_settings_errors_
		 * above_form 翻转为下方去重渲染件钉。翻钉理由：w70 真机实锤 ×2 重复——WP 核心
		 * admin-header.php 尾部 parent_file=options-general.php 分支 require
		 * options-head.php 无条件 settings_errors()（本页=add_options_page 子页恒命中），
		 * 与本调用对同一 transient 双渲染（settings_errors 无 render-once 守卫）；且实站
		 * 外部 admin JS 搬移面把 WP 原生 notice 形态条搬入向导 panel-1（hidden 面板）
		 * ——w70「step=2 深链条在隐藏面板」/w71-02「步 3 落地帧未见条」同源。位置语义
		 * （容器页头区、form 外上方）平移保留到新渲染件 render_wizard_save_notice()
		 * （.wk-notice 形态=搬移面不命中；absorb_wizard_save_notice 吸收核心 transient
		 * =去重）。机制=替换而非位置迁移，钉体断言随批翻转（WizardSaveNoticeDedupTest
		 * 承载新行为契约）。
		 * =============================================================== */

		public function test_render_wizard_renders_dedup_notice_above_form(): void {
			$body = self::body_of( self::settings_page_src(), 'render_wizard' );

			$this->assertStringNotContainsString(
				'settings_errors()',
				$body,
				'【批 T3T4 翻转】WP 原生 settings_errors() 调用退役（×2 双渲染根因面——核心通道与本调用并存，见上翻钉注记）'
			);
			$this->assertStringContainsString(
				'self::render_wizard_save_notice()',
				$body,
				'向导容器必须渲染去重提示条件（stash 单次渲染——核心 transient 已被 absorb_wizard_save_notice 吸收删除）'
			);
			$this->assertNotFalse(
				strpos( $body, '<form' ),
				'向导容器内存在保存表单（锚点形态自检）'
			);
			self::assertLessThan(
				strpos( $body, '<form' ),
				(int) strpos( $body, 'self::render_wizard_save_notice()' ),
				'提示条位置=容器页头区、表单外上方（FA-CACHE ⑦ 位语义平移——不随步进面板显隐而消失/隐藏）'
			);
		}
	}
}
