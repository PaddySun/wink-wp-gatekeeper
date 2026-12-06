<?php
/**
 * 【0.9.10 批③】IP 解析失真看门件契约测试（设置页顶部管理黄条 + 诊断面板状态行）。
 *
 * 病灶（DIAG-A站误拦-2026-12-02 候选 2 / 嫌疑#1 看门面）：受信网段清单过期 / CDN
 * 轮换新网段 → 转发头静默回到 ignored_untrusted → IP 面全乱（TrustStub ip_hash /
 * VerifyCache 键 / 限流桶三族语义整体污染，A 站本轮误拦根因形态）——现状仅诊断
 * 面板可人工发现，站长零感知。direct 模式头在场形态已有 Tab④ 页顶黄条（AUDIT-FIX
 * P0-E1②），但「配置了 xff/custom_header 而对端不再受信」的静默回归无任何告警面。
 *
 * 处方契约（本批钉面）：
 *   ① 纯函数 IpDiagnostic::forward_header_ignored（零 WP 依赖、单一来源）：
 *      direct 模式 → 复用 IpResolver::proxy_header_conflict（既有判定不另起炉灶）；
 *      非 direct 模式 → 典型代理头族（PROXY_HEADER_SERVER_KEYS 单一来源）在场 且
 *      resolve() 五态 ip_src=ignored_untrusted（头在场但对端不受信被忽略）→ true；
 *      头族全缺 → 恒 false（真直连/无头环境零告警噪音=正常态零输出）。
 *   ② 零行为外泄红线：纯提醒——不改解析、不改闸路径、不自动改配置；消费面仅
 *      设置页顶部黄条（notice_yellow_bar 单源，锚 id=wk-ip-distort-alert）+ 诊断
 *      面板状态行（IpDiagnostic::analyze 矩阵 forward_ignored 键同源）。
 *
 * @package WinkGatekeeper\Tests
 */

declare( strict_types=1 );

namespace WinkGatekeeper\Tests;

use PHPUnit\Framework\TestCase;
use WinkGatekeeper\Ip\IpDiagnostic;
use WinkGatekeeper\Ip\IpResolver;

final class IpForwardIgnoredTest extends TestCase {

	/**
	 * 仓库根相对路径源码读取（source-scan 钉宿主）。
	 *
	 * @param string $rel 仓库根相对路径。
	 * @return string
	 */
	private static function src( string $rel ): string {
		$src = file_get_contents( dirname( __DIR__ ) . '/' . $rel );
		self::assertIsString( $src, "{$rel} 必须可读" );
		return (string) $src;
	}

	/** 典型 CDN 转发头 $_SERVER 片段（EO 权威头 + XFF）。 */
	private function cdn_headers(): array {
		return array(
			'HTTP_EO_CONNECTING_IP' => '203.0.113.7',
			'HTTP_X_FORWARDED_FOR'  => '203.0.113.7',
		);
	}

	/* ---------- ① 纯函数判定矩阵 ---------- */

	public function test_direct_mode_delegates_to_proxy_header_conflict(): void {
		$server = array( 'REMOTE_ADDR' => '198.51.100.2' ) + $this->cdn_headers();
		$this->assertTrue(
			IpDiagnostic::forward_header_ignored( $server, array( 'ip_source' => 'direct' ) ),
			'direct + 典型代理头在场 → true（IpResolver::proxy_header_conflict 单一来源复用——既有 Tab④ 判定不另起炉灶）'
		);
		$this->assertSame(
			IpResolver::proxy_header_conflict( 'direct', $server ),
			IpDiagnostic::forward_header_ignored( $server, array( 'ip_source' => 'direct' ) ),
			'direct 档判定必须与既有纯函数逐位一致（单一来源纪律）'
		);
	}

	public function test_configured_mode_untrusted_peer_headers_ignored(): void {
		// xff 模式 + 未配受信网段（清单过期/CDN 轮换形态）：头在场但 REMOTE_ADDR 不受信 → 被忽略。
		$server = array( 'REMOTE_ADDR' => '198.51.100.2' ) + $this->cdn_headers();
		$this->assertTrue(
			IpDiagnostic::forward_header_ignored( $server, array( 'ip_source' => 'xff' ) ),
			'xff + 头在场 + 对端不受信（ip_src=ignored_untrusted）→ true——清单过期静默回归的看门形态'
		);
	}

	public function test_custom_header_mode_untrusted_peer_detected(): void {
		$server = array(
			'REMOTE_ADDR'           => '198.51.100.2',
			'HTTP_CF_CONNECTING_IP' => '203.0.113.9',
		);
		$this->assertTrue(
			IpDiagnostic::forward_header_ignored( $server, array( 'ip_source' => 'custom_header', 'custom_header' => 'CF-Connecting-IP' ) ),
			'custom_header 模式同面（CF 轮换新网段 → 头被忽略）→ true'
		);
	}

	public function test_configured_mode_trusted_peer_reads_headers_no_alert(): void {
		// xff + REMOTE_ADDR ∈ 受信段（RFC1918 10/8）→ 头被正常读取（ip_src=xff）→ 无告警。
		$server   = array( 'REMOTE_ADDR' => '10.0.0.1' ) + $this->cdn_headers();
		$settings = array( 'ip_source' => 'xff', 'trusted_proxies' => array( 'custom' => "10.0.0.0/8\n" ) );
		$this->assertFalse(
			IpDiagnostic::forward_header_ignored( $server, $settings ),
			'受信对端头正常消费 → false（配置健康态零告警噪音）'
		);
	}

	public function test_no_proxy_headers_zero_output_normal_state(): void {
		$server = array( 'REMOTE_ADDR' => '198.51.100.2' );
		$this->assertFalse(
			IpDiagnostic::forward_header_ignored( $server, array( 'ip_source' => 'xff' ) ),
			'头族全缺 → 恒 false（正常态零输出钉——无 CDN 纯直连/无头环境零噪音）'
		);
		$this->assertFalse(
			IpDiagnostic::forward_header_ignored( array(), array() ),
			'空 $_SERVER/空设置 → false（防御形态）'
		);
	}

	public function test_non_proxy_headers_do_not_trigger(): void {
		$server = array(
			'REMOTE_ADDR' => '198.51.100.2',
			'HTTP_ACCEPT' => 'text/html',
		);
		$this->assertFalse(
			IpDiagnostic::forward_header_ignored( $server, array( 'ip_source' => 'xff' ) ),
			'非代理头族（HTTP_ACCEPT）不触发（vendor 无关零网段知识——PROXY_HEADER_SERVER_KEYS 单一来源）'
		);
	}

	public function test_empty_header_values_do_not_trigger(): void {
		$server = array(
			'REMOTE_ADDR'            => '198.51.100.2',
			'HTTP_X_FORWARDED_FOR'   => '   ',
			'HTTP_EO_CONNECTING_IP'  => '',
		);
		$this->assertFalse(
			IpDiagnostic::forward_header_ignored( $server, array( 'ip_source' => 'direct' ) ),
			'空头值/纯空白头值不触发（proxy_header_conflict 既有负例口径一致）'
		);
	}

	/* ---------- ② analyze() 矩阵键同源 ---------- */

	public function test_analyze_matrix_carries_forward_ignored_key(): void {
		$hot = array( 'REMOTE_ADDR' => '198.51.100.2' ) + $this->cdn_headers();
		$hot_matrix = IpDiagnostic::analyze( $hot, array( 'ip_source' => 'xff' ), 1000000 );
		$this->assertArrayHasKey( 'forward_ignored', $hot_matrix, 'analyze 矩阵必须携带 forward_ignored 键（诊断面板/页顶黄条单一数据源）' );
		$this->assertTrue( $hot_matrix['forward_ignored'], '热态（头在场被忽略）矩阵值 true' );

		$cold = array( 'REMOTE_ADDR' => '198.51.100.2' );
		$cold_matrix = IpDiagnostic::analyze( $cold, array( 'ip_source' => 'xff' ), 1000000 );
		$this->assertFalse( $cold_matrix['forward_ignored'], '冷态（无头）矩阵值 false' );
	}

	/* ---------- ③ 消费面接线（设置页顶部黄条 + 诊断面板状态行） ---------- */

	public function test_settingspage_top_bar_wiring_present(): void {
		$page = self::src( 'includes/settings/SettingsPage.php' );
		$this->assertMatchesRegularExpression(
			'/IpDiagnostic::forward_header_ignored[\s\S]{0,900}notice_yellow_bar[\s\S]{0,600}wk-ip-distort-alert/',
			$page,
			'设置页顶部黄条接线：forward_header_ignored 判定与 notice_yellow_bar 渲染相邻且带 wk-ip-distort-alert 锚（helper 单源复用——无空接线）'
		);
	}

	public function test_diagnostic_panel_status_line_wiring_present(): void {
		$page = self::src( 'includes/settings/SettingsPage.php' );
		$start = strpos( $page, 'private static function render_ip_diagnostic_panel' );
		$this->assertNotFalse( $start, 'render_ip_diagnostic_panel 必须存在' );
		$open  = strpos( $page, '{', $start );
		$depth = 0;
		$body  = '';
		$len   = strlen( $page );
		for ( $i = $open; $i < $len; $i++ ) {
			if ( '{' === $page[ $i ] ) {
				$depth++;
			} elseif ( '}' === $page[ $i ] ) {
				$depth--;
				if ( 0 === $depth ) {
					$body = substr( $page, $open, $i - $open + 1 );
					break;
				}
			}
		}
		$this->assertStringContainsString(
			"\$panel['forward_ignored']",
			$body,
			'诊断面板函数体必须消费 analyze 矩阵 forward_ignored 键渲染状态行（同步加行——不只页顶黄条）'
		);
	}

	public function test_pure_function_reuses_existing_single_sources(): void {
		$diag = self::src( 'includes/ip/IpDiagnostic.php' );
		$this->assertStringContainsString(
			'IpResolver::proxy_header_conflict',
			$diag,
			'direct 档必须复用既有 proxy_header_conflict（处方红线——不另起炉灶）'
		);
		$this->assertStringContainsString(
			'PROXY_HEADER_SERVER_KEYS',
			$diag,
			'头族清单必须消费 IpResolver::PROXY_HEADER_SERVER_KEYS 单一来源（不写死头名）'
		);
	}
}
