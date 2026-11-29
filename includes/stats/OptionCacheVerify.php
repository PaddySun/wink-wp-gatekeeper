<?php
/**
 * Option 对象缓存写后校验兜底（批 FA-CACHE，2026-11-29）。
 *
 * 背景（w69 定性——统筹档案 docs/reports/FEEDBACK-W68-1-2026-11-28.md 终态节）：用户
 * 生产站（WP 7.1.5 + Redis Object Cache 3.0.2 active）B 机复刻站重放实锤「update_option
 * 写库成功但对象缓存失效未生效」形态——Redis 键 TTL -1 持旧值，get_option 永远回旧值，
 * 界面显示旧值=「保存无效」假象；CLI 手动 wp_cache_delete 后自愈。本类把该「缓存假象」
 * 从持续态降为自愈：写后 verify-read，不符则二次清理（同核心双键口径），三重失败才
 * 落单行观测登记（drop-in 级故障非插件可救）。
 *
 * 挂点（WP 核心 update_option_{option_name} 动态 action）：该钩子在 update_option 成功
 * 路径完成自身缓存清理**之后**触发（核心回调签名=($old_value, $new_value)）——若核心的
 * 缓存失效动作因环境异常未生效，此处校验即能观测到「缓存与新值不符」=本类兜底窗口；
 * 健康路径（核心清理已生效）一次 get_option + 一次 md5 即返回，零 delete 零日志零副作用。
 *
 * 覆盖面：mount() 恒挂不限 admin（wpeval/CLI 写路径同样覆盖；settings 更新低频保存面
 * 零成本负担）。比对口径 md5(serialize())——键序敏感全等（update 后读回与写入同序，
 * 健康路径恒命中；同内容异键序=不符→走清理，语义如实钉于 OptionCacheVerifyTest）。
 *
 * 桩注记（tests/bootstrap.php）：本类命名空间下的 get_option/wp_cache_delete/error_log
 * 为非全限定调用——生产语境命名空间回退 WP 全局函数/PHP 内建（语义全等零变化）；
 * 测试语境命中 WinkGatekeeper\Stats 命名空间桩族（批 FA-CACHE 新增三桩，可编程 store）。
 *
 * @package WinkGatekeeper
 */

declare( strict_types=1 );

namespace WinkGatekeeper\Stats;

use WinkGatekeeper\Settings\SettingsPage;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // 禁止直接访问（S2-F1 纵深加固——类文件直访零执行，守卫为纵深面）。
}

final class OptionCacheVerify {

	/**
	 * 挂载（Bootstrap::boot 消费）：update_option_{wink_gatekeeper_settings} 动态 action。
	 *
	 * 优先级 10 / accepted_args 2——核心回调签名 ($old_value, $new_value)，本类只消费
	 * $new_value（写入值），$old_value 形参占位保持签名对齐。WP add_action 同回调同
	 * 优先级幂等，重复 boot 不叠加。
	 *
	 * @return void
	 */
	public static function mount(): void {
		add_action(
			'update_option_' . SettingsPage::OPTION_NAME,
			array( self::class, 'verify' ),
			10,
			2
		);
	}

	/**
	 * 写后 verify-read 校验（update_option_{name} 动态 action 回调）。
	 *
	 * 三段语义：
	 *   ① 首读（核心缓存清理后态）== 写入值 → return（健康路径，零副作用）；
	 *   ② 不符 → 二次清理（与核心 update_option 自身清理同款双键口径：
	 *      {option_name}/options + alloptions/options）→ 重读一致 → return（自愈面）；
	 *   ③ 重读仍旧 → error_log 单行观测（三重失败=drop-in 级故障——对象缓存无视删除，
	 *      非插件可救；残余风险登记面，站长侧解法=Flush Cache / wp cache flush）。
	 *
	 * @param mixed $old_value 旧值（核心回调签名占位，本类不消费）。
	 * @param mixed $new_value 写入值（update_option 落库内容）。
	 * @return void
	 */
	public static function verify( $old_value, $new_value ): void {
		unset( $old_value );

		$read_back = get_option( SettingsPage::OPTION_NAME );
		if ( self::same( $read_back, $new_value ) ) {
			return; // ① 健康路径：核心缓存失效已生效。
		}

		// ② 二次清理（主 option 键 + alloptions 聚合键——update_option 内部清理同款口径）。
		wp_cache_delete( SettingsPage::OPTION_NAME, 'options' );
		wp_cache_delete( 'alloptions', 'options' );

		$read_back = get_option( SettingsPage::OPTION_NAME );
		if ( self::same( $read_back, $new_value ) ) {
			return; // ② 自愈：重读即新值，界面显示随之落定。
		}

		// ③ 残余失真：单行观测（英文原文直出——观测日志不入 i18n 目录，本批零新键）。
		error_log( '[wink-gatekeeper] option cache stale after double invalidation' );
	}

	/**
	 * 全等判定（md5(serialize) 口径——键序敏感，数组/标量/嵌套统一形态）。
	 *
	 * $new_value 与读回可能为未变化值时的不同引用同内容——serialize 口径按内容逐位
	 * 比对（键序敏感），引用差异不误报。
	 *
	 * @param mixed $read_back 读回值。
	 * @param mixed $new_value 写入值。
	 * @return bool
	 */
	private static function same( $read_back, $new_value ): bool {
		return md5( serialize( $read_back ) ) === md5( serialize( $new_value ) );
	}
}
