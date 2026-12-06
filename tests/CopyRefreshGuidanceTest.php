<?php
/**
 * 【0.9.10 批④】拦截文案补强契约测试（浏览器返回/缓存残留旧票据语境的刷新指引）。
 *
 * 病灶（DIAG-A站误拦-2026-12-02 候选 4）：两类拦截文案在 ①所修场景（bfcache 旧票
 * 重发/缓存旧副本）下误导访客——
 *   captcha_missing「One wink missing — complete human verification, then hit submit.」
 *   在无按钮模式与免验撤销场景下访客找不到出路（普通刷新也救不回缓存旧副本）；
 *   user_retry 档「Refresh the page and try again.」（F018=票据已消费族）在缓存
 *   旧票场景普通刷新同样无效（须强刷/关页面重开）。
 *
 * 处方（i18n 面最小方案——两既有键就地改文，零新增键、零拦截页结构改动）：
 *   ① Copywork::defaults captcha_missing 追加强刷指引（Ctrl+F5 / 关页重开）；
 *   ② 驱动 refresh 档 hint（Aliyun verdict_for user_retry 族 + Tencent 共用串）
 *     追加「浏览器后退恢复的缓存旧票据」语境指引（关页重开）。
 * 共用串说明：「Refresh the page and try again.」为阿里/腾讯两驱动共用 msgid
 * （ticket 重试族同一语义），就地改文一处生效四处消费——两驱动指引一致。
 *
 * @package WinkGatekeeper\Tests
 */

declare( strict_types=1 );

namespace WinkGatekeeper\Tests;

use PHPUnit\Framework\TestCase;
use WinkGatekeeper\Drivers\captcha\AliyunCaptchaDriver;
use WinkGatekeeper\Drivers\captcha\TencentCaptchaDriver;
use WinkGatekeeper\Intercept\Copywork;

final class CopyRefreshGuidanceTest extends TestCase {

	/** ① captcha_missing 强刷指引（缓存旧副本语境）。 */
	public function test_captcha_missing_carries_stale_cache_guidance(): void {
		$defaults = Copywork::defaults();
		$message  = $defaults['messages']['captcha_missing'];
		self::assertStringContainsString(
			'force refresh (Ctrl+F5)',
			$message,
			'captcha_missing 文案必须含强刷指引（普通刷新救不回缓存旧副本——候选 4 病灶）'
		);
		self::assertStringContainsString(
			'close and reopen the page',
			$message,
			'captcha_missing 文案必须含关页重开台阶'
		);
		// 原语义保留：过码后提交的主指引不变（只追加，不换语义）。
		self::assertStringContainsString(
			'complete human verification, then hit submit',
			$message,
			'原「完成人机验证再点提交」主指引保留（追加式改文——不换语义）'
		);
	}

	/** ② 阿里 refresh 档（F018=票据已消费族所在档）追加缓存旧票指引。 */
	public function test_aliyun_refresh_hint_carries_stale_ticket_guidance(): void {
		$verdict = AliyunCaptchaDriver::verdict_for( false, 'F018' );
		self::assertSame( 'refresh', $verdict['hint_kind'], 'F018 ∈ user_retry 档 → refresh（既有分档回归）' );
		self::assertStringContainsString(
			'cached stale ticket',
			(string) $verdict['hint'],
			'refresh 档文案必须点名缓存旧票据语境（bfcache 旧票重发场景普通刷新无效）'
		);
		self::assertStringContainsString(
			'close the page and reopen it',
			(string) $verdict['hint'],
			'refresh 档文案必须含关页重开台阶（普通刷新救不回）'
		);
	}

	/** ② 腾讯共用串同批生效（同一 msgid 四处消费——两驱动指引一致）。 */
	public function test_tencent_shared_refresh_hint_updated(): void {
		$hint = (string) TencentCaptchaDriver::verdict_for( 7, 'tok' )['hint'];
		self::assertStringContainsString(
			'cached stale ticket',
			$hint,
			'腾讯驱动共用 refresh 串同批更新（同一 msgid——指引一致）'
		);
	}
}
