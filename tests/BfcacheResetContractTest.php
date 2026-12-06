<?php
/**
 * 【0.9.10 批①】bfcache 回退复位契约测试（pageshow persisted 票据/容器复位）。
 *
 * 病灶（DIAG-A站误拦-2026-12-02 §1⑤/嫌疑#5）：gatekeeper.js 全状态落 DOM、零
 * pageshow 处理——拦截页/结果页 → 浏览器返回，bfcache 恢复同一页面实例：已消费
 * 票据域值残留 + 容器 data-wk-token="1" 仍在 + H5-a 提交等待期禁用态残留 → 再点
 * 提交走拦截链② token 直通把已消费旧票原样重发（S*** F018 族的必要载体）。
 *
 * 修复契约（本批钉面）：
 *   ① gatekeeper.js 顶层 pageshow 监听在场且 persisted 守卫先行（正常导航/首次
 *      加载零行为变化——只在 event.persisted 分支复位）；
 *   ② 复位函数按 wkGateDrivers[data-driver].tokenFields（适配器单一来源）清空
 *      票据隐藏域 + 清 wk_trust 凭证域 + 移除 data-wk-token + 派发 wk-gate-expire
 *      （复用既有 markToken(false)→refreshLocks 回退链——不另起炉灶）；
 *   ③ 复位函数不写死任何驱动票据域名（红线：适配器语义零改动，只消费其既有
 *      tokenFields 声明）；
 *   ④ 表单残留标志（data-wk-submitting/data-wk-gating/data-wk-resubmit）清除 +
 *      提交控件禁用态还原（只还原带 data-wk-gate-disabled 标记的控件——不碰
 *      主题自身禁用逻辑）；submit-gate 容器控件恒可点语义（W2·R3）由还原面承接。
 *   ⑤ 适配器重臂接线：适配器在 pagehide 已 stopTimers（90s TTL 计时器跨页死亡）
 *      且 show() 有 done 防重入守卫——调度器复位派发 wk-gate-expire 后，适配器
 *      必须就地走既有 invalidateToken() 复位闭包态（done/loading），否则经典形态
 *      验证按钮点击静默无效（复位不完整=冻死换皮）。接线只消费适配器自身既有
 *      复位路径（与 F019 时效回退同款语义），不改任何既有行为分支。
 *   ⑥ min.js 同步重建纪律：gatekeeper.min.js 与两适配器 min 同批重建（源码串
 *      pageshow/persisted 在 min 产物中在场——逐串抽查）。
 *
 * 主题先例：Newsprint comments-form.js:100-103 pageshow persisted 复位（仅复位
 * 主题自身禁用态）——本批把同款语义落到 wink 全状态面。
 *
 * @package WinkGatekeeper\Tests
 */

declare( strict_types=1 );

namespace WinkGatekeeper\Tests;

use PHPUnit\Framework\TestCase;

final class BfcacheResetContractTest extends TestCase {

	/**
	 * 仓库根相对路径源码读取（FrontendJsContractTest 同形态）。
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
	 * 提取具名函数体（花括号配平——FrontendJsContractTest::functionBody 同形态）。
	 *
	 * @param string $src  源码全文。
	 * @param string $name 函数名。
	 * @return string 函数体（含首尾花括号）。
	 */
	private static function functionBody( string $src, string $name ): string {
		$start = strpos( $src, 'function ' . $name );
		self::assertNotFalse( $start, "函数 {$name} 必须存在" );
		$open  = strpos( $src, '{', $start );
		$depth = 0;
		$len   = strlen( $src );
		for ( $i = $open; $i < $len; $i++ ) {
			if ( '{' === $src[ $i ] ) {
				$depth++;
			} elseif ( '}' === $src[ $i ] ) {
				$depth--;
				if ( 0 === $depth ) {
					return substr( $src, $open, $i - $open + 1 );
				}
			}
		}
		self::fail( "函数 {$name} 花括号不配平" );
		return '';
	}

	/* ---------- ① pageshow persisted 处理器在场 + 守卫先行 ---------- */

	public function test_gatekeeper_has_pageshow_persisted_handler(): void {
		$js = self::src( 'assets/js/gatekeeper.js' );
		self::assertStringContainsString(
			"addEventListener( 'pageshow'",
			$js,
			'gatekeeper.js 顶层 pageshow 监听必须在场（批①——bfcache 回退复位入口；此前全仓 0 命中）'
		);
		self::assertStringContainsString(
			'event.persisted',
			$js,
			'pageshow 处理器必须消费 event.persisted（bfcache 恢复判据）'
		);
	}

	public function test_pageshow_guard_zero_change_on_normal_navigation(): void {
		$js = self::src( 'assets/js/gatekeeper.js' );
		self::assertMatchesRegularExpression(
			"/if \(\s*! event\.persisted\s*\)\s*\{\s*return;/",
			$js,
			'persisted 守卫必须先行（!event.persisted → return——正常导航/首次加载零行为变化红线）'
		);
	}

	/* ---------- ② 复位语义：tokenFields 单一来源 + wk_trust + data-wk-token + expire 链 ---------- */

	public function test_reset_clears_token_fields_via_adapter_registry(): void {
		$body = self::functionBody( self::src( 'assets/js/gatekeeper.js' ), 'resetForBfcache' );
		self::assertStringContainsString(
			'tokenFields',
			$body,
			'复位必须按适配器 tokenFields 声明遍历清空票据域（单一来源——适配器语义零改动红线）'
		);
		self::assertStringContainsString(
			'input[name="wk_trust"]',
			$body,
			'复位必须清空 wk_trust 凭证域（信用免验凭证同样不得跨 bfcache 复用——免验链旧凭证重发面）'
		);
		self::assertStringContainsString(
			"removeAttribute( 'data-wk-token' )",
			$body,
			'复位必须移除容器 data-wk-token（拦截链② 直通的唯一判据——不移除=旧票直通原样存活）'
		);
		self::assertStringContainsString(
			"'wk-gate-expire'",
			$body,
			'复位必须派发 wk-gate-expire（复用既有 markToken(false)→refreshLocks 回退链——不另起炉灶）'
		);
	}

	public function test_reset_does_not_hardcode_driver_field_names(): void {
		$body = self::functionBody( self::src( 'assets/js/gatekeeper.js' ), 'resetForBfcache' );
		foreach ( array( 'wk_captcha_verify_param', 'wk_captcha_ticket', 'wk_captcha_randstr' ) as $field ) {
			self::assertStringNotContainsString(
				$field,
				$body,
				"复位函数不得写死驱动票据域 {$field}（调度器不认驱动 id 契约——域名单一来源=适配器 tokenFields 声明）"
			);
		}
	}

	/* ---------- ④ 表单残留标志清除 + 提交控件还原 ---------- */

	public function test_reset_clears_form_residue_flags_and_restores_controls(): void {
		$body = self::functionBody( self::src( 'assets/js/gatekeeper.js' ), 'resetForBfcache' );
		self::assertStringContainsString(
			"'data-wk-submitting'",
			$body,
			'复位必须清 data-wk-submitting 残留标志（H5-a 提交等待期快照残留）'
		);
		self::assertStringContainsString(
			"'data-wk-gating'",
			$body,
			'复位必须清 data-wk-gating 残留标志（验证等待期快照残留——存留会抑制 H5-a Toast 语义）'
		);
		self::assertStringContainsString(
			"'data-wk-resubmit'",
			$body,
			'复位必须清 data-wk-resubmit 残留标志（一次性续提 bypass 标记——存留=下次提交免费直通）'
		);
		self::assertStringContainsString(
			"'data-wk-gate-disabled'",
			$body,
			'复位必须还原带 data-wk-gate-disabled 标记的禁用提交控件（H5-a 残留禁用=返回后表单冻死病灶）'
		);
		self::assertStringContainsString(
			'isSubmitGate',
			$body,
			'控件还原必须按 submit-gate 语义收口（经典容器控件由 expire→refreshLocks 链重新禁用——'
			. 'submit-gate 容器控件恒可点 W2·R3 由还原面承接）'
		);
	}

	/* ---------- ⑤ 适配器重臂接线（done/loading 闭包态复位） ---------- */

	public function test_aliyun_adapter_rearms_on_expire_event(): void {
		$js = self::src( 'assets/js/drivers/aliyun.js' );
		self::assertMatchesRegularExpression(
			"/container\.addEventListener\(\s*'wk-gate-expire'/",
			$js,
			'aliyun 适配器必须监听容器 wk-gate-expire（pagehide 已 stopTimers + show() done 守卫——'
			. '调度器复位后闭包态 done/loading 不复位=经典按钮点击静默无效）'
		);
		self::assertMatchesRegularExpression(
			"/addEventListener\(\s*'wk-gate-expire'[\s\S]{0,400}invalidateToken\(\)/",
			$js,
			'aliyun 重臂接线必须走既有 invalidateToken()（F019 时效回退同款复位路径——适配器语义零新增红线）'
		);
	}

	public function test_tencent_adapter_rearms_on_expire_event(): void {
		$js = self::src( 'assets/js/drivers/tencent.js' );
		self::assertMatchesRegularExpression(
			"/container\.addEventListener\(\s*'wk-gate-expire'/",
			$js,
			'tencent 适配器必须监听容器 wk-gate-expire（同 aliyun——闭包态 done/loading 复位）'
		);
		self::assertMatchesRegularExpression(
			"/addEventListener\(\s*'wk-gate-expire'[\s\S]{0,400}invalidateToken\(\)/",
			$js,
			'tencent 重臂接线必须走既有 invalidateToken()（适配器语义零新增红线）'
		);
	}

	/* ---------- ⑥ min.js 同步重建纪律 ---------- */

	public function test_gatekeeper_min_js_rebuilt_in_sync(): void {
		$min = self::src( 'assets/js/gatekeeper.min.js' );
		self::assertStringContainsString( 'pageshow', $min, 'gatekeeper.min.js 必须同批重建（pageshow 串在场——改源不重建=线上行为不进位）' );
		self::assertStringContainsString( 'persisted', $min, 'gatekeeper.min.js persisted 守卫串在场（逐串抽查）' );
		self::assertStringContainsString( 'wk_trust', $min, 'gatekeeper.min.js wk_trust 清空串在场（逐串抽查）' );
		self::assertStringContainsString( 'data-wk-token', $min, 'gatekeeper.min.js data-wk-token 移除串在场（逐串抽查）' );
	}

	public function test_adapter_min_js_rebuilt_in_sync(): void {
		self::assertStringContainsString(
			'wk-gate-expire',
			self::src( 'assets/js/drivers/aliyun.min.js' ),
			'aliyun.min.js 必须同批重建（wk-gate-expire 重臂接线串在场）'
		);
		self::assertStringContainsString(
			'wk-gate-expire',
			self::src( 'assets/js/drivers/tencent.min.js' ),
			'tencent.min.js 必须同批重建（wk-gate-expire 重臂接线串在场）'
		);
	}
}
