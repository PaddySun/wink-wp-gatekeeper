<?php
/**
 * RmwLock——option 读-改-写临界区锁（【AUDIT-FIX 2026-12·M3】独立审计修复批）。
 *
 * 病灶：StatsCache/Usage/LlmUsage/UrlAuditWorker 队列等 option 读改写链（get_option→
 * 修改→update_option）无任何并发防护，评论洪水（本插件运行常态）下丢计数/丢队列条目/
 * 当日配额读数偏低致超配外呼。本件以 wp_cache_add 短 TTL 互斥键串行化 RMW 段。
 *
 * 降级语义：无持久对象缓存（wp_using_ext_object_cache()=false）→ 锁原语不可用，
 * 直接执行（与 AtomicCounter 降级口径一致——低并发共享主机维持现行行为，如实登记）；
 * 有限次重试拿锁失败 → 直接执行（可用性优先，竞窗收窄为仅该次，不因锁饥饿丢事件）。
 *
 * @package WinkGatekeeper\Stats
 */

declare( strict_types=1 );

namespace WinkGatekeeper\Stats;

use WinkGatekeeper\Gates\AtomicCounter;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // 禁止直接访问（S2-F1 纵深加固——类文件直访零执行，守卫为纵深面）。
}

final class RmwLock {

	/**
	 * 锁 TTL（秒）——持锁段为一次 get/modify/update option 往返，3 秒远超正常耗时；
	 * 持锁方崩溃由 TTL 自然回收（无死锁遗留）。
	 */
	private const LOCK_TTL = 3;

	/**
	 * 拿锁重试次数 × 间隔（μs）——有持久缓存主机上并发 RMW 的排队窗口。
	 */
	private const LOCK_TRIES = 4;

	/**
	 * 在临界区内执行 RMW（可用时）：拿锁成功→执行→释放；无持久对象缓存/拿锁重试
	 * 耗尽→直接执行（降级语义见类注）。
	 *
	 * @param string   $key 锁键（调用方自带业务前缀，如 'stats'/'usage'/'urlqueue'）。
	 * @param callable $fn  RMW 闭包（get_option 修改 update_option 全段在内）。
	 * @return mixed 闭包返回值原样透传。
	 */
	public static function run( string $key, callable $fn ) {
		if ( ! function_exists( 'wp_using_ext_object_cache' ) || ! wp_using_ext_object_cache()
			|| ! function_exists( 'wp_cache_add' ) ) {
			return $fn(); // 无持久对象缓存 → 锁原语不可用，直接执行（现行语义零变化）。
		}
		$lock = 'wk_rmw_' . $key;
		for ( $i = 0; $i < self::LOCK_TRIES; $i++ ) {
			if ( wp_cache_add( $lock, 1, AtomicCounter::GROUP, self::LOCK_TTL ) ) {
				try {
					return $fn();
				} finally {
					if ( function_exists( 'wp_cache_delete' ) ) {
						wp_cache_delete( $lock, AtomicCounter::GROUP );
					}
				}
			}
			usleep( 100000 + $i * 100000 ); // 100/200/300/400ms——总等待上限 1s。
		}
		return $fn(); // 拿锁重试耗尽：可用性优先直跑（竞窗仅该次——如实登记）。
	}
}
