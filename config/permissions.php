<?php
/**
 * 权限点定义（分组仅用于界面展示）
 * data.all / data.dept 决定数据范围，未拥有则默认为 data.self
 */
return [
    '客户管理' => [
        'customer.view'    => '查看客户',
        'customer.create'  => '录入客资',
        'customer.edit'    => '编辑客户资料',
        'customer.delete'  => '删除客户',
        'customer.assign'  => '分配客资给员工',
        'customer.recycle' => '回收客资到公海',
        'customer.claim'   => '领取公海客资',
        'customer.export'  => '导出客户数据',
        'customer.import'  => '批量导入客资',
        'customer.merge'   => '查重与合并客户',
    ],
    '跟进管理' => [
        'followup.view'   => '查看跟进记录',
        'followup.create' => '新增跟进记录',
        'followup.delete' => '删除跟进记录',
    ],
    '录音管理' => [
        'recording.view'    => '查看通话录音',
        'recording.upload'  => '上传通话录音',
        'recording.analyze' => 'AI 分析录音',
        'recording.delete'  => '删除通话录音',
    ],
    '产品与合同' => [
        'product.view'    => '查看产品',
        'product.manage'  => '管理产品',
        'contract.view'   => '查看合同',
        'contract.manage' => '管理合同',
    ],
    '数据与报表' => [
        'report.view' => '查看统计报表',
        'data.dept'   => '数据范围：本部门',
        'data.all'    => '数据范围：全部',
        'log.view'    => '查看操作日志',
    ],
    '系统管理' => [
        'user.manage'    => '员工账号管理',
        'role.manage'    => '角色与权限管理',
        'system.setting' => '系统参数设置',
    ],
];
