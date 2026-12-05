<?php
/**
 * AUDIT-FIX 2026-12 批回归门（独立审计 4 域深查裁定件——维护者审核意见收口批）。
 *
 * 本批件与审核意见对照（PR#1 PaddySun 审核结论后更正）：
 *   件#2 应用密码通道计数（M2）：LoginGate::hook_app_password_errors 挂
 *      wp_authenticate_application_password_errors（Bootstrap 注册 source-scan 钉）；
 *      失败码落 classify_error_code default 档 = IP-only（行为级断言）。
 *   件#3 RMW 原子性（M3）：新增 includes/stats/RmwLock.php（wp_cache_add 互斥 + 降级
 *      直跑语义）；本件单测环境恒走降级直跑路径（无 WP 函数守卫）——run() 返回闭包值、
 *      异常透传、降级语义行为级断言；互斥路径的键前缀/锁 TTL 以 source-scan 钉。
 *   件#4 EventId 进位死锁（L5）：EventsTable MAX 取队头改数值化排序——source-scan 钉
 *      CAST(SUBSTRING_INDEX(event_no 在场、SELECT MAX(event_no) 退役；EventId 纯函数
 *      10000 进位已在 EventIdTest 钉，不重复。
 *   件#6 合并残留清理（L10）：Bootstrap checking_submit 键收敛单条（substr_count==1 钉，
 *      顺带复 phpstan −1）；admin-brand.js L10N 定义块单份（substr_count==1 钉）。
 *   复审致命回归钉（R2）：OpenAiCompatibleReviewDriver::record_usage RMW 闭包必须带
 *      use ( $prompt_tokens, $completion_tokens )——2026-12-05 审核实证缺失即
 *      Undefined variable → LlmUsage TypeError 500（php -l 覆盖不到的形态，钉住）。
 *   M1（腾讯容灾票结构校验）依审核结论撤回——本文件钉 verdict_for 三参形态保持
 *      （防再引入签名漂移翻在案契约）。
 *
 * 路径纪律（bc5e3c5 教训）：全部 source-scan 路径字面量逐段 case-sensitive 对照
 * 真实文件树。
 *
 * @package WinkGatekeeper\Tests
 */

declare( strict_types=1 );

namespace WinkGatekeeper\Tests;

use PHPUnit\Framework\TestCase;
use WinkGatekeeper\Gates\LoginCounters;
use WinkGatekeeper\Stats\RmwLock;

final class AuditFixBatch202612Test extends TestCase {

	/* ---------------------------------------------------------------
	 * 件#2 应用密码通道计数（M2）
	 * --------------------------------------------------------------- */

	/**
	 * Bootstrap 注册 wp_authenticate_application_password_errors（source-scan 钉）。
	 *
	 * @return void
	 */
	public function test_bootstrap_registers_app_password_errors_hook(): void {
		$src = (string) file_get_contents( __DIR__ . '/../includes/Bootstrap.php' );
		$this->assertStringContainsString(
			"add_filter( 'wp_authenticate_application_password_errors', array( \$this->login_gate, 'hook_app_password_errors' ), 10, 3 );",
			$src
		);
	}

	/**
	 * LoginGate 消费方法在场（source-scan 钉——方法名签名形态）。
	 *
	 * @return void
	 */
	public function test_login_gate_has_app_password_hook_method(): void {
		$src = (string) file_get_contents( __DIR__ . '/../includes/gates/LoginGate.php' );
		$this->assertStringContainsString( 'public function hook_app_password_errors( $error, $user = null, $request = array() )', $src );
		$this->assertStringContainsString( '$this->hook_wp_login_failed( $username, $error );', $src );
	}

	/**
	 * 行为级：invalid_application_password 落 classify_error_code default 档（IP-only，
	 * user 维不计）——与第三方码兜底口径一致（真实分类函数断言）。
	 *
	 * @return void
	 */
	public function test_invalid_application_password_classifies_ip_only(): void {
		$dims = LoginCounters::classify_error_code( 'invalid_application_password' );
		$this->assertTrue( $dims['ip'] );
		$this->assertFalse( $dims['user'] );
	}

	/* ---------------------------------------------------------------
	 * 件#3 RMW 原子性（M3）——RmwLock
	 * --------------------------------------------------------------- */

	/**
	 * RmwLock 文件在场且降级语义守卫完整（source-scan 钉：无持久对象缓存直跑 + 重试
	 * 耗尽直跑，两类守卫均在 run() 内）。
	 *
	 * @return void
	 */
	public function test_rmw_lock_degradation_guards_present(): void {
		$src = (string) file_get_contents( __DIR__ . '/../includes/stats/RmwLock.php' );
		$this->assertStringContainsString( "! function_exists( 'wp_using_ext_object_cache' ) || ! wp_using_ext_object_cache()", $src );
		$this->assertStringContainsString( 'wp_cache_add( $lock, 1, AtomicCounter::GROUP, self::LOCK_TTL )', $src );
		// 重试耗尽直跑（可用性优先——不因锁饥饿丢事件）。
		$this->assertStringContainsString( 'return $fn(); // 拿锁重试耗尽', $src );
	}

	/**
	 * 行为级：run() 透传闭包返回值（单测环境无 WP 函数 → 降级直跑路径）。
	 *
	 * @return void
	 */
	public function test_rmw_lock_returns_closure_value(): void {
		$result = RmwLock::run( 'test_key', static fn(): string => 'ok-value' );
		$this->assertSame( 'ok-value', $result );
	}

	/**
	 * 行为级：run() 闭包内修改引用参数生效（RMW 语义——闭包外可见写回）。
	 *
	 * @return void
	 */
	public function test_rmw_lock_closure_mutates_bound_state(): void {
		$state = array( 'n' => 0 );
		RmwLock::run( 'test_key2', static function () use ( &$state ): void {
			$state['n'] = 42;
		} );
		$this->assertSame( 42, $state['n'] );
	}

	/* ---------------------------------------------------------------
	 * 件#4 EventId 进位死锁（L5）——EventsTable 数值化排序钉
	 * --------------------------------------------------------------- */

	/**
	 * EventsTable 队头查询为数值化排序形态；字典序 MAX(event_no) 退役
	 * （source-scan 钉——进位 >9999 后字典序恒回 4 位最大值的病灶面）。
	 *
	 * @return void
	 */
	public function test_events_table_uses_numeric_ordering_for_max(): void {
		$src = (string) file_get_contents( __DIR__ . '/../includes/stats/EventsTable.php' );
		$this->assertStringContainsString( 'CAST(SUBSTRING_INDEX(event_no, \'-\', -1) AS UNSIGNED) DESC', $src );
		$this->assertStringNotContainsString( 'SELECT MAX(event_no)', $src );
	}

	/* ---------------------------------------------------------------
	 * 件#6 合并残留清理（L10）
	 * --------------------------------------------------------------- */

	/**
	 * Bootstrap checking_submit 键恰好一条（重复键 i18n 统计失真 + phpstan 告警源）。
	 *
	 * @return void
	 */
	public function test_bootstrap_checking_submit_key_defined_once(): void {
		$src = (string) file_get_contents( __DIR__ . '/../includes/Bootstrap.php' );
		$this->assertSame( 1, substr_count( $src, "'checking_submit' =>" ) );
	}

	/**
	 * admin-brand.js L10N 定义块恰好一份（var L10N 单声明；min 同步面另由
	 * M5FixAssetVer 族钉存在性，此处只钉源码）。
	 *
	 * @return void
	 */
	public function test_admin_brand_l10n_block_defined_once(): void {
		$src = (string) file_get_contents( __DIR__ . '/../assets/js/admin-brand.js' );
		$this->assertSame( 1, substr_count( $src, 'var L10N' ) );
	}

	/* ---------------------------------------------------------------
	 * 复审致命回归钉（R2）——LLM 用量闭包 use 子句
	 * --------------------------------------------------------------- */

	/**
	 * OpenAiCompatibleReviewDriver::record_usage RMW 闭包必须捕获
	 * $prompt_tokens/$completion_tokens——缺失即 Undefined variable →
	 * LlmUsage::record TypeError（2026-12-05 审核实证 500 形态；php -l 不可见，
	 * 以源码钉封死再犯面）。
	 *
	 * @return void
	 */
	public function test_llm_usage_rmw_closure_captures_token_vars(): void {
		$src = (string) file_get_contents( __DIR__ . '/../includes/drivers/review/OpenAiCompatibleReviewDriver.php' );
		$this->assertStringContainsString( "RmwLock::run( 'llm_usage', function () use ( \$prompt_tokens, \$completion_tokens ): void {", $src );
	}

	/**
	 * 同型调用点 UrlJudgeEngine::record_usage 闭包同钉（一点对一点——审核意见指名的
	 * 对照面）。
	 *
	 * @return void
	 */
	public function test_url_judge_engine_rmw_closure_captures_token_vars(): void {
		$src = (string) file_get_contents( __DIR__ . '/../includes/urlaudit/UrlJudgeEngine.php' );
		$this->assertStringContainsString( "RmwLock::run( 'llm_usage', function () use ( \$caller, \$prompt_tokens, \$completion_tokens ): void {", $src );
	}

	/* ---------------------------------------------------------------
	 * M1 撤回钉——verdict_for 三参形态保持
	 * --------------------------------------------------------------- */

	/**
	 * M1 依维护者审核结论撤回：TencentCaptchaDriver::verdict_for 保持三参签名
	 * （防再引入签名漂移翻在案容灾放行契约——test_verify_trerror_fallback_ticket_passes
	 * 与 CaptchaDriverV11Test 五条契约钉的静态前提）。
	 *
	 * @return void
	 */
	public function test_tencent_verdict_for_signature_unchanged_three_params(): void {
		$src = (string) file_get_contents( __DIR__ . '/../includes/drivers/captcha/TencentCaptchaDriver.php' );
		$this->assertStringContainsString( 'public static function verdict_for( int $code, string $ticket, string $policy = self::DISASTER_POLICY_ALLOW ): array {', $src );
		$this->assertStringNotContainsString( 'is_wellformed_disaster_ticket', $src );
		$this->assertStringNotContainsString( 'trerror-malformed', $src );
	}
}
