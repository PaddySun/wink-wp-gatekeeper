<?php
/**
 * 【0.9.10 批②】百度云审 reject 待审化新键 reject_types_to_review 契约测试。
 *
 * 病灶（DIAG-A站误拦-2026-12-02 §Q4）：BaiduTextModerationDriver conclusionType=2
 * 无条件直拒——真访客正常内容被广告法(370502)类误杀即硬拦无待审出路（S*** 型：
 * 正常吐槽 AI 垃圾评论的中文留言被判 37-广告法，直拒+入垃圾留档，访客零感知零补救）。
 * 三云审驱动唯一无软化档者：tencent_tms 有 reject_score=80 阈值降档先例、阿里绿
 * RiskLevel medium→review 先例，百度没有。
 *
 * 处方契约（本批钉面）：
 *   ① 新设置键 review.cloud.baidu.reject_types_to_review（文本=逗号分隔百度主类型号，
 *      默认空串=零行为变化——对齐 reject_score「误杀防线」语义；空/关=现行直拒）；
 *   ② 驱动侧三态分档：conclusionType=2 且首条命中类型 ∈ 清单 → 降档 REVIEW（复用
 *      既有待审收口路径——M3「误杀入待审」通道，reason/hits 保留原值可溯源 +
 *      map_conclusion 输出 reject_downgraded=true 供事件 meta 侧证）；
 *      未命中清单 → 现行直拒；键空/缺省 → 现行直拒（存量零变化）；
 *   ③ 降档只作用于 conclusionType=2（1=PASS / 3=REVIEW 既有 / 4=ERROR 零变化）；
 *   ④ UI：Tab③ 百度卡高级折叠区新行（wk-baidu-reject-types）；
 *   ⑤ i18n 全链：新 UI 键走 catalog+五命令（I18nInfraTest 计数钉随批翻转）。
 *
 * 零外呼红线：真实广告法审计外呼不做实测——单测/schema 层验证（传输脊内存闭包
 * 夹具），真机行为验证归 A 机用户部署后自测。
 *
 * @package WinkGatekeeper\Tests
 */

declare( strict_types=1 );

namespace WinkGatekeeper\Tests;

use PHPUnit\Framework\TestCase;
use WinkGatekeeper\Http\RemoteClient;
use WinkGatekeeper\Drivers\Review\BaiduTextModerationDriver;
use WinkGatekeeper\Settings\Sanitize;
use WinkGatekeeper\Settings\SettingsSchema;
use WinkGatekeeper\Verdict;

final class BaiduRejectToReviewTest extends TestCase {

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

	/** 结论型响应夹具：conclusionType=2 + 首条命中 type 37 广告法 subType 370502（S*** WK-0020 同型）。 */
	private static function ad_law_body( int $first_type = 37, int $sub_type = 370502 ): string {
		return (string) json_encode( array(
			'log_id'         => 17942280572500285,
			'conclusion'     => '不合规',
			'conclusionType' => 2,
			'data'           => array(
				array(
					'type'       => $first_type,
					'subType'    => $sub_type,
					'conclusion' => '不合规',
					'msg'        => '存在广告法风险',
					'hits'       => array(),
				),
			),
		), JSON_UNESCAPED_UNICODE );
	}

	/** token 端点成功响应夹具（BaiduTextModerationDriverTest 同形态）。 */
	private static function token_ok_body(): string {
		return (string) json_encode( array(
			'access_token' => 'test-access-token-1',
			'expires_in'   => 2592000,
		) );
	}

	/**
	 * 带自定义设置与内存 token 缓存的驱动（传输序夹具——零外呼）。
	 *
	 * @param array<string, mixed> $baidu baidu 设置子树。
	 * @param array<int, array>    $raws  传输响应序（token 在前、审核在后）。
	 * @param array<int, array>    $log   传输调用捕获（引用）。
	 * @param array<string, string> $cache token 缓存（引用）。
	 */
	private static function driver_with_baidu( array $baidu, array $raws, array &$log = array(), array &$cache = array() ): BaiduTextModerationDriver {
		$settings = array(
			'review' => array( 'cloud' => array( 'baidu' => $baidu + array( 'api_key' => 'AK-test', 'secret_key' => 'SK-test' ) ) ),
		);
		return new BaiduTextModerationDriver(
			$settings,
			self::sequence_client( $raws, $log ),
			static function ( string $key ) use ( &$cache ) {
				return $cache[ $key ] ?? null;
			},
			static function ( string $key, string $token, int $ttl ) use ( &$cache ) {
				if ( '' === $token ) {
					unset( $cache[ $key ] );
					return;
				}
				$cache[ $key ] = $token;
			}
		);
	}

	/**
	 * 传输脊序贯夹具（BaiduTextModerationDriverTest client_sequence 同形态——RemoteClient
	 * fetch 闭包注入返回原始响应，本文件自持一份防跨文件私有耦合）。
	 *
	 * @param array<int, array> $raws 响应序（耗尽后重复末项）。
	 * @param array<int, array> $log  调用捕获（引用）。
	 * @return RemoteClient
	 */
	private static function sequence_client( array $raws, array &$log = array() ): RemoteClient {
		return new RemoteClient(
			static function ( string $url, array $args ) use ( &$log, &$raws ) {
				$log[] = array( $url, $args );
				$raw   = count( $raws ) > 1 ? array_shift( $raws ) : $raws[0];
				return $raw;
			},
			static function ( string $usage_key ) {},
			static function (): void {}
		);
	}

	/* ---------- ① schema/清洗/registry 三面新键钉 ---------- */

	public function test_schema_default_is_empty_string_zero_behavior_change(): void {
		$defaults = SettingsSchema::defaults();
		$baidu    = $defaults['review']['cloud']['baidu'];
		$this->assertArrayHasKey( 'reject_types_to_review', $baidu, '百度子树必须带 reject_types_to_review 默认键' );
		$this->assertSame( '', $baidu['reject_types_to_review'], '默认空串=零行为变化（对齐 tencent_tms.reject_score 误杀防线先例的默认形态）' );
	}

	public function test_merge_defaults_backfills_legacy_trees(): void {
		$legacy = array( 'review' => array( 'cloud' => array( 'baidu' => array( 'api_key' => 'AK', 'secret_key' => 'SK' ) ) ) );
		$merged = SettingsSchema::merge_defaults( $legacy );
		$this->assertSame( '', $merged['review']['cloud']['baidu']['reject_types_to_review'], '旧设置树 merge_defaults 回填新键（存量站升级零缺键）' );
		$this->assertSame( 'AK', $merged['review']['cloud']['baidu']['api_key'], 'merge_defaults 不覆盖已存值' );
	}

	public function test_sanitize_rules_register_text_key(): void {
		$rules = Sanitize::rules();
		$this->assertSame( 'text', $rules['review.cloud.baidu.reject_types_to_review'] ?? null, '清洗映射必须登记 reject_types_to_review=text' );
	}

	public function test_registry_settings_declare_new_key(): void {
		$settings = BaiduTextModerationDriver::registry_entry()['settings'];
		$this->assertArrayHasKey( 'reject_types_to_review', $settings, 'registry settings 七维声明必须带新键（Tab③ 渲染单一来源）' );
		$this->assertSame( 'text', $settings['reject_types_to_review']['type'] );
		$this->assertSame( 'text', $settings['reject_types_to_review']['sanitize'] );
	}

	/* ---------- ② 清单解析纯函数 ---------- */

	public function test_parse_reject_types_matrix(): void {
		$this->assertSame( array( 37, 12 ), BaiduTextModerationDriver::parse_reject_types( '37, 12' ), '逗号+空格混合分隔' );
		$this->assertSame( array( 37 ), BaiduTextModerationDriver::parse_reject_types( '37' ), '单值' );
		$this->assertSame( array( 37, 12 ), BaiduTextModerationDriver::parse_reject_types( '37,,12；37 abc' ), '杂质段剔除+去重（中文分号/字母段不入清单）' );
		$this->assertSame( array(), BaiduTextModerationDriver::parse_reject_types( '' ), '空串=空清单（默认零行为变化）' );
		$this->assertSame( array(), BaiduTextModerationDriver::parse_reject_types( 'abc, -' ), '全杂质=空清单（不崩溃）' );
	}

	/* ---------- ③ map_conclusion 三态分档（命中→待审 / 未命中→直拒 / 空键→现行） ---------- */

	public function test_map_conclusion_hit_type_downgrades_to_review(): void {
		$decoded = json_decode( self::ad_law_body( 37, 370502 ), true );
		$mapped  = BaiduTextModerationDriver::map_conclusion( $decoded, array( 37, 12 ) );
		$this->assertSame( Verdict::REVIEW, $mapped['verdict'], '首条命中 37 ∈ 清单 → 降档 REVIEW（待审出路——真访客广告法误杀止损）' );
		$this->assertTrue( $mapped['reject_downgraded'], '降档必须落 reject_downgraded 旗标（事件 meta 侧证溯源）' );
		$this->assertSame( '不合规:37-Advertising law(subType=370502)', $mapped['reason'], 'reason 保留原值可溯源（不撒谎）' );
		$this->assertSame( array( '37-Advertising law(subType=370502)' ), $mapped['hits'], 'hits 保留原值' );
	}

	public function test_map_conclusion_miss_type_keeps_reject(): void {
		$decoded = json_decode( self::ad_law_body( 12, 4 ), true );
		$mapped  = BaiduTextModerationDriver::map_conclusion( $decoded, array( 37 ) );
		$this->assertSame( Verdict::REJECT, $mapped['verdict'], '首条命中 12 ∉ 清单[37] → 现行直拒' );
		$this->assertFalse( $mapped['reject_downgraded'] );
	}

	public function test_map_conclusion_empty_list_keeps_current_reject(): void {
		$decoded = json_decode( self::ad_law_body(), true );
		$default = BaiduTextModerationDriver::map_conclusion( $decoded );
		$this->assertSame( Verdict::REJECT, $default['verdict'], '缺省（无清单参）= 现行直拒（既有调用零变化）' );
		$this->assertFalse( $default['reject_downgraded'] );
		$empty = BaiduTextModerationDriver::map_conclusion( $decoded, array() );
		$this->assertSame( Verdict::REJECT, $empty['verdict'], '空清单 = 现行直拒（键空=零行为变化）' );
		$this->assertFalse( $empty['reject_downgraded'] );
	}

	public function test_downgrade_scoped_to_conclusion_type_2_only(): void {
		$list = array( 37, 12 );
		$p = BaiduTextModerationDriver::map_conclusion( json_decode( (string) json_encode( array( 'conclusion' => '合规', 'conclusionType' => 1 ) ), true ), $list );
		$this->assertSame( Verdict::PASS, $p['verdict'], 'conclusionType=1 → PASS 零变化' );
		$s = BaiduTextModerationDriver::map_conclusion( json_decode( (string) json_encode( array( 'conclusion' => '疑似', 'conclusionType' => 3 ) ), true ), $list );
		$this->assertSame( Verdict::REVIEW, $s['verdict'], 'conclusionType=3 → REVIEW 既有待审（非降档）' );
		$this->assertFalse( $s['reject_downgraded'], '疑似档原生 REVIEW 不打降档旗标' );
		$f = BaiduTextModerationDriver::map_conclusion( json_decode( (string) json_encode( array( 'conclusion' => '审核失败', 'conclusionType' => 4 ) ), true ), $list );
		$this->assertSame( Verdict::ERROR, $f['verdict'], 'conclusionType=4 → ERROR 零变化' );
	}

	/* ---------- ④ check() 编排：设置键消费 + last_meta 侧证 ---------- */

	public function test_check_downgrades_reject_to_review_via_settings_key(): void {
		$cache = array();
		$log   = array();
		$driver = self::driver_with_baidu(
			array( 'reject_types_to_review' => '37' ),
			array(
				array( 'response' => array( 'code' => 200 ), 'body' => self::token_ok_body() ),
				array( 'response' => array( 'code' => 200 ), 'body' => self::ad_law_body( 37, 370502 ) ),
			),
			$log,
			$cache
		);
		$verdict = $driver->check( '正常吐槽内容', array( 'content' => '正常吐槽内容' ) );
		$this->assertSame( Verdict::REVIEW, $verdict->verdict(), '命中清单 → verdict=review（复用既有待审收口路径——入待审站长定夺）' );
		$this->assertTrue( (bool) ( $driver->last_check_meta()['reject_downgraded'] ?? false ), 'last_meta 侧证降档发生' );
		$this->assertSame( 2, $driver->last_check_meta()['conclusionType'], 'meta conclusionType 保留原值（2 不合规）' );
		$this->assertSame( array( '37-Advertising law(subType=370502)' ), $driver->last_check_meta()['hits'], 'meta hits 保留原值可溯源' );
	}

	public function test_check_empty_key_keeps_current_reject(): void {
		$cache = array();
		$log   = array();
		$driver = self::driver_with_baidu(
			array(),
			array(
				array( 'response' => array( 'code' => 200 ), 'body' => self::token_ok_body() ),
				array( 'response' => array( 'code' => 200 ), 'body' => self::ad_law_body( 37, 370502 ) ),
			),
			$log,
			$cache
		);
		$verdict = $driver->check( '正常吐槽内容', array( 'content' => '正常吐槽内容' ) );
		$this->assertSame( Verdict::REJECT, $verdict->verdict(), '键空/缺省 = 现行直拒（存量站零行为变化）' );
		$this->assertFalse( (bool) ( $driver->last_check_meta()['reject_downgraded'] ?? true ) );
	}

	/* ---------- ⑤ Tab③ UI 行在位（source-scan 锚） ---------- */

	public function test_settingspage_baidu_advanced_fold_renders_new_field(): void {
		$page = self::src( 'includes/settings/SettingsPage.php' );
		$this->assertStringContainsString(
			"array( 'review', 'cloud', 'baidu', 'reject_types_to_review' )",
			$page,
			'Tab③ 百度卡必须渲染 reject_types_to_review 字段（field_name 路径单一来源）'
		);
		$this->assertMatchesRegularExpression(
			'/wk-baidu-reject-types[\s\S]{0,600}reject_types_to_review/',
			$page,
			'wk-baidu-reject-types id 锚与字段路径相邻（同 table 行——无空接线）'
		);
	}
}
