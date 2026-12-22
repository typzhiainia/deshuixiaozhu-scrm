<?php

namespace App\Support;

/**
 * 手机号码归属地识别
 *
 * 识别依据是号段（号码前 7 位）到「省份 / 城市 / 运营商」的映射，数据由
 * bin/build-phone-data.php 从公开号段库生成，运行时只读：
 *   data/phone_codes.php   省份 / 城市 / 运营商字典
 *   data/phone_area.dat    定长记录的游程索引（按号段升序，二分查找，约 1.5MB）
 *
 * 之所以不把 40 万条号段直接放进 PHP 数组：那样每次请求都要吃掉几十 MB 内存。
 * 这里用「游程编码 + 定长记录 + 二分查找」，单次查询只读几条记录，内存开销恒定。
 */
class PhoneArea
{
    /** 单条游程记录宽度，需与 bin/build-phone-data.php 保持一致 */
    private const RECORD_WIDTH = 14;

    private static ?array $dict = null;
    private static $handle = null;
    private static int $recordCount = -1;

    /** 进程内查询缓存，避免列表页重复查同一号段 */
    private static array $cache = [];

    /**
     * 已知修正：数据集的运营商标注滞后于最新号段分配，这里按前 3 位覆盖
     *
     * 192 为 2022 年起中国广电的公众移动通信号段，196 为中国联通号段，
     * 数据集仍把它们记在原有运营商名下，仅覆盖运营商，归属地仍以数据集为准。
     */
    private const CARRIER_OVERRIDE = [
        '192' => '中国广电',
        '196' => '中国联通',
    ];

    /**
     * 兜底号段规则：前 3 位 => 运营商
     *
     * 仅当号段索引文件缺失或号段比数据文件更新时使用。索引文件命中时一律以文件为准，
     * 因为它按前 7 位区分（能识别虚拟运营商与跨运营商共用号段）。
     */
    private const PREFIX_CARRIER = [
        '中国移动' => [
            '134', '135', '136', '137', '138', '139', '147', '148', '150', '151',
            '152', '157', '158', '159', '172', '178', '182', '183', '184', '187',
            '188', '195', '197', '198',
        ],
        '中国联通' => [
            '130', '131', '132', '145', '146', '155', '156', '166', '175', '176',
            '185', '186', '196',
        ],
        '中国电信' => [
            '133', '149', '153', '173', '174', '177', '180', '181', '189', '190',
            '191', '193', '199',
        ],
        '中国广电' => ['192'],
    ];

    /**
     * 归一化手机号：取出 11 位号码本体
     *
     * 兼容「+86 138 0013 8000」「8613800138000」「138-0013-8000」等写法，
     * 无法识别为手机号时返回 null（座机、分机、空值等一律视为无归属地）。
     */
    public static function normalize(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if (!is_string($digits) || $digits === '') {
            return null;
        }
        if (strlen($digits) === 13 && strncmp($digits, '86', 2) === 0) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 14 && strncmp($digits, '086', 3) === 0) {
            $digits = substr($digits, 3);
        }
        if (strlen($digits) !== 11 || $digits[0] !== '1' || $digits[1] === '0') {
            return null;
        }
        return $digits;
    }

    /**
     * 查询归属地
     *
     * @return array{phone:string,prefix:string,carrier:?string,province:?string,city:?string,area_code:?string,zip:?string}|null
     */
    public static function lookup(?string $phone): ?array
    {
        $number = self::normalize($phone);
        if ($number === null) {
            return null;
        }

        $prefix = (int) substr($number, 0, 7);
        if (array_key_exists($prefix, self::$cache)) {
            $cached = self::$cache[$prefix];
            return $cached === null ? null : array_merge($cached, ['phone' => $number]);
        }

        $result = null;
        $run = self::findRun($prefix);
        if ($run !== null) {
            $dict     = self::dict();
            $cityMeta = $dict['cities'][$run['city']] ?? null;
            $result = [
                'prefix'    => (string) $prefix,
                'carrier'   => $dict['carriers'][$run['carrier']] ?? null,
                'province'  => $dict['provinces'][$run['province']] ?? null,
                'city'      => $cityMeta[1] ?? null,
                'area_code' => $cityMeta[2] ?? '',
                'zip'       => $cityMeta[3] ?? '',
            ];
        }
        // 修正要在写入缓存前完成，否则命中缓存的号码拿不到修正后的运营商
        $result = self::applyCarrierOverride($number, $result);
        self::$cache[$prefix] = $result;

        return $result === null ? null : array_merge($result, ['phone' => $number]);
    }

    /**
     * 应用运营商已知修正（见 CARRIER_OVERRIDE）
     */
    private static function applyCarrierOverride(string $number, ?array $area): ?array
    {
        $override = self::CARRIER_OVERRIDE[substr($number, 0, 3)] ?? null;
        if ($override === null) {
            return $area;
        }
        if ($area === null) {
            return ['prefix' => substr($number, 0, 7), 'carrier' => $override,
                'province' => null, 'city' => null, 'area_code' => '', 'zip' => ''];
        }
        $area['carrier'] = $override;
        return $area;
    }

    /**
     * 号码对应的运营商
     */
    public static function carrier(?string $phone): ?string
    {
        $area = self::lookup($phone);
        if ($area !== null && !empty($area['carrier'])) {
            return $area['carrier'];
        }

        $number = self::normalize($phone);
        if ($number === null) {
            return null;
        }
        $prefix = substr($number, 0, 3);
        foreach (self::PREFIX_CARRIER as $carrier => $prefixes) {
            if (in_array($prefix, $prefixes, true)) {
                return $carrier;
            }
        }
        return null;
    }

    /**
     * 归属地短标签，如「山东 济南」；直辖市去重后显示「北京」
     */
    public static function label(?string $phone): ?string
    {
        $area = self::lookup($phone);
        if ($area === null || empty($area['province'])) {
            return null;
        }
        return self::compose($area['province'], $area['city']);
    }

    public static function compose(?string $province, ?string $city): ?string
    {
        if ($province === null || $province === '') {
            return $city !== null && $city !== '' ? $city : null;
        }
        if ($city === null || $city === '' || $city === $province) {
            return $province;
        }
        return $province . ' ' . $city;
    }

    /**
     * 省份列表（字典顺序）
     *
     * @return array<int,string>
     */
    public static function provinces(): array
    {
        return self::dict()['provinces'] ?? [];
    }

    /**
     * 省份 => 城市列表，供「省份 / 城市」联动下拉使用
     *
     * @return array<string,array<int,string>>
     */
    public static function citiesByProvince(): array
    {
        $dict = self::dict();
        $out  = [];
        foreach (($dict['cities'] ?? []) as $meta) {
            $province = $dict['provinces'][$meta[0]] ?? null;
            if ($province === null || $meta[1] === '') {
                continue;
            }
            $out[$province][] = $meta[1];
        }
        foreach ($out as $province => $cities) {
            $cities = array_values(array_unique($cities));
            sort($cities, SORT_NATURAL | SORT_FLAG_CASE);
            $out[$province] = $cities;
        }
        return $out;
    }

    /**
     * 区号 / 邮编（按省份 + 城市）
     *
     * @return array{0:string,1:string}|null
     */
    public static function areaCode(?string $province, ?string $city): ?array
    {
        if ($city === null || $city === '') {
            return null;
        }
        $dict = self::dict();
        foreach (($dict['cities'] ?? []) as $meta) {
            if ($meta[1] === $city && ($province === null || ($dict['provinces'][$meta[0]] ?? null) === $province)) {
                return [$meta[2], $meta[3]];
            }
        }
        return null;
    }

    /**
     * 号段索引是否可用
     */
    public static function available(): bool
    {
        return self::recordCount() > 0;
    }

    // ------------------------------------------------------------------
    //  索引读取
    // ------------------------------------------------------------------

    private static function dict(): array
    {
        if (self::$dict === null) {
            $file = BASE_PATH . '/data/phone_codes.php';
            self::$dict = is_file($file) ? (array) require $file : [];
        }
        return self::$dict;
    }

    private static function recordCount(): int
    {
        if (self::$recordCount < 0) {
            $file = BASE_PATH . '/data/phone_area.dat';
            $size = is_file($file) ? (int) filesize($file) : 0;
            self::$recordCount = intdiv($size, self::RECORD_WIDTH);
        }
        return self::$recordCount;
    }

    /**
     * 二分查找：最后一个「起始号段 <= 目标号段」的游程必定覆盖目标号段
     */
    private static function findRun(int $prefix): ?array
    {
        $total = self::recordCount();
        if ($total === 0) {
            return null;
        }

        $low  = 0;
        $high = $total - 1;
        $hit  = null;

        while ($low <= $high) {
            $mid  = intdiv($low + $high, 2);
            $line = self::readRecord($mid);
            if ($line === null) {
                break;
            }
            if ($line['start'] <= $prefix) {
                $hit  = $line;
                $low  = $mid + 1;
            } else {
                $high = $mid - 1;
            }
        }

        return $hit;
    }

    /**
     * 读取第 N 条游程记录
     *
     * 记录格式（定长 14 字节）：
     *   0-6   起始号段（7 位十进制）
     *   7-8   省份下标（2 位十六进制）
     *   9-11  城市下标（3 位十六进制）
     *   12    运营商下标（1 位十六进制）
     *   13    换行
     */
    private static function readRecord(int $index): ?array
    {
        $handle = self::handle();
        if ($handle === null) {
            return null;
        }
        if (fseek($handle, $index * self::RECORD_WIDTH) !== 0) {
            return null;
        }
        $raw = fread($handle, self::RECORD_WIDTH);
        if ($raw === false || strlen($raw) < 13) {
            return null;
        }

        return [
            'start'   => (int) substr($raw, 0, 7),
            'province' => (int) hexdec(substr($raw, 7, 2)),
            'city'     => (int) hexdec(substr($raw, 9, 3)),
            'carrier'  => (int) hexdec(substr($raw, 12, 1)),
        ];
    }

    private static function handle()
    {
        if (self::$handle === null) {
            $file = BASE_PATH . '/data/phone_area.dat';
            self::$handle = is_file($file) ? @fopen($file, 'rb') : false;
        }
        return self::$handle === false ? null : self::$handle;
    }
}
