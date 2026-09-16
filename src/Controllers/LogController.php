<?php

namespace App\Controllers;

use App\Models\ActivityLog;
use App\Support\Acl;

/**
 * 系统操作日志
 */
class LogController extends Controller
{
    public function index(): void
    {
        Acl::authorize('log.view');

        $filters = $this->filters(['keyword', 'module', 'user_id', 'date_from', 'date_to']);
        $result = ActivityLog::paginateOperations($filters, $this->page(), $this->perPage());

        $this->view('logs.index', [
            'title'   => '操作日志',
            'items'   => $result['items'],
            'total'   => $result['total'],
            'page'    => $result['page'],
            'pages'   => $result['pages'],
            'filters' => $filters,
            'users'   => Acl::assignableUsers(),
            'modules' => ActivityLog::modules(),
        ]);
    }
}
