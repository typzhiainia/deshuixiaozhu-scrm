<?php
/**
 * 全局配置
 */
return [

    'app' => [
        'name'     => '客资跟进管理系统',
        'short'    => 'CRM',
        'timezone' => 'Asia/Shanghai',
        'debug'    => true,
        'per_page' => 15,
    ],

    /**
     * 数据库：driver = sqlite（零配置，开箱即用）| mysql
     */
    'database' => [
        'driver' => 'sqlite',

        'sqlite' => [
            'path' => BASE_PATH . '/storage/crm.sqlite',
        ],

        'mysql' => [
            'host'     => '127.0.0.1',
            'port'     => 3306,
            'database' => 'crm',
            'username' => 'root',
            'password' => '',
            'charset'  => 'utf8mb4',
        ],
    ],

    'security' => [
        'session_name'   => 'crm_session',
        'login_max_fail' => 5,     // 连续失败次数
        'lock_minutes'   => 15,    // 锁定分钟数
        'password_min'   => 6,
    ],

    /**
     * 业务规则
     */
    'business' => [

        // 超过 N 天未跟进自动回收至公海
        'auto_recycle_days' => 15,

        // 员工每日领取公海客资上限（员工表 max_claim_per_day 可单独覆盖）
        'claim_limit_per_day' => 5,

        // 上下级流转关系：当前状态 => 允许流转到的状态
        'transitions' => [
            'pool'      => ['following', 'invalid'],
            'new'       => ['following', 'intent', 'invalid'],
            'following' => ['intent', 'deal', 'invalid', 'pool'],
            'intent'    => ['deal', 'following', 'invalid'],
            'deal'      => ['following', 'invalid'],
            'invalid'   => ['following', 'pool'],
        ],

        // 客户状态
        'statuses' => [
            'pool'      => ['label' => '公海池',   'tone' => 'neutral'],
            'new'       => ['label' => '新客资',   'tone' => 'primary'],
            'following' => ['label' => '跟进中',   'tone' => 'warning'],
            'intent'    => ['label' => '意向客户', 'tone' => 'violet'],
            'deal'      => ['label' => '已成交',   'tone' => 'success'],
            'invalid'   => ['label' => '无效/流失', 'tone' => 'danger'],
        ],

        // 优先级
        'priorities' => [
            'low'    => ['label' => '低',   'tone' => 'neutral'],
            'medium' => ['label' => '中',   'tone' => 'primary'],
            'high'   => ['label' => '高',   'tone' => 'warning'],
            'urgent' => ['label' => '紧急', 'tone' => 'danger'],
        ],

        // 渠道来源
        'channels' => [
            '官网表单', '百度竞价', '抖音', '小红书', '微信社群',
            '电话营销', '转介绍', '展会活动', '线下门店', '其他',
        ],

        // 客户意向等级
        'intents' => [
            'A' => ['label' => 'A 高意向', 'tone' => 'success'],
            'B' => ['label' => 'B 中意向', 'tone' => 'primary'],
            'C' => ['label' => 'C 低意向', 'tone' => 'warning'],
            'D' => ['label' => 'D 暂无意向', 'tone' => 'neutral'],
        ],

        // 跟进方式
        'follow_types' => ['电话', '微信', '上门拜访', '邮件', '短信', '其他'],

        // 行业（录入时可下拉或自定义）
        'industries' => ['互联网', '制造业', '教育培训', '医疗健康', '建筑工程', '批发零售', '物流运输', '金融保险', '企业服务', '其他'],

        // 区域
        'regions' => ['北京', '上海', '广州', '深圳', '杭州', '成都', '武汉', '西安', '南京', '苏州', '其他'],

        // 自动回收时豁免的状态（已成交/已判定无效的不回收）
        'recycle_skip_statuses' => ['deal', 'invalid'],
    ],

    /**
     * 通话录音（App 端上传 + AI 分析）
     *
     * ai.llm.driver:
     *   none - 未接入 LLM，录音保留在待分析状态
     *   mock - 本地演示用，返回固定分析结果，便于先跑通流程
     *   http - OpenAI 兼容接口（endpoint/model/api_key 填入后生效）
     */
    'recordings' => [
        'storage_dir'           => BASE_PATH . '/storage/recordings',
        'max_mb'                => 100,
        'allowed_ext'           => ['m4a', 'amr', 'wav', 'mp3', 'aac', '3gp'],
        'auto_create_customer'  => true,
        'ai' => [
            'auto_analyze'   => true,
            'auto_followup'  => true,
            'llm' => [
                'driver'  => 'none',
                'endpoint'=> '',
                'model'   => '',
                'api_key' => '',
            ],
        ],
    ],

    /**
     * 在线更新（接入得水小筑多产品更新中心）
     * 建议把数据库、AI 密钥与自定义更新源写在 config/config.local.php，避免升级时冲突。
     */
    'updates' => [
        'server'    => rtrim((string) (getenv('UPDATE_SERVER') ?: 'https://data.centos.club'), '/'),
        'product'   => 'scrm',
        'telemetry' => in_array(strtolower((string) (getenv('UPDATE_TELEMETRY') ?: 'false')), ['1', 'true', 'yes', 'on'], true),
        'timeout'   => 120,
    ],
];
