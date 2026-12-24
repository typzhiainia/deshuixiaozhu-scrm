/* ============================================================
 * UIKit · 交互增强层 v1.0
 * ------------------------------------------------------------
 * 零依赖渐进增强：脚本失效时页面仍按传统方式提交，功能不受影响
 * 引入：<script src="js/uikit.js" defer></script>
 * 必须用 defer —— 它在 DOMContentLoaded 之后初始化
 *
 * 声明式约定（写在 HTML 属性上即可，不用写 JS）
 *   <form data-ajax>                  无刷新提交
 *   data-ajax="redirect"（默认）      成功后跳转到服务端返回地址
 *   data-ajax="list"                  成功后只刷新 data-list-* 区域，保留滚动与筛选状态
 *   data-ajax="reload"                成功后整页刷新
 *   data-ajax="stay"                  只弹提示，不跳转不刷新
 *   data-confirm="文案"               用自定义弹窗替代原生 confirm
 *     data-confirm-title / -ok / -danger   弹窗标题 / 按钮文字 / 危险样式
 *   data-autosubmit                   筛选表单：条件改动即自动查询（关键字防抖）
 *   data-list-head / -chips / -results   可局部替换的列表区域
 *   data-area-province / -city / -group  省市级联下拉
 *   data-chart + .kit-chart-hit           数据点悬停浮层
 *   data-flash-alert                  服务端渲染的提示，收敛为 Toast
 *   data-check-all="选择器"            点击后批量勾选 / 取消匹配的复选框（全选本页）
 *   <a data-no-ajax>                  该链接不走局部刷新
 *   <meta name="login-url" content="/login">
 *                                     登录失效 / 退出登录的跳转目标
 *
 * 后端契约（服务端判断 AJAX：X-Requested-With 或 Accept: application/json）
 *   {"ok":true,"redirect":"/x"}                      成功，跳转
 *   {"ok":true,"message":"已保存"}                    成功，只提示
 *   {"ok":false,"message":"…","errors":{"f":"…"}}    HTTP 422，字段级校验失败
 *   HTTP 401 / 419                                   登录失效，前端跳 login-url
 *   非 JSON 响应                                     自动回退传统整页提交
 *
 * 可调用的 API：UIKit.toast / UIKit.confirm / UIKit.refreshList / UIKit.progress
 * ============================================================ */
(function () {
    'use strict';

    var doc = document;
    var FLASH_KEY = 'uikit:flash';
    var LIST_SELECTORS = ['[data-list-head]', '[data-list-chips]', '[data-list-results]'];

    /* ------------------------------------------------------------
     * 顶部加载进度条
     * ---------------------------------------------------------- */
    var progressBar = null;

    function progressStart() {
        if (!progressBar) {
            progressBar = doc.createElement('div');
            progressBar.className = 'kit-progress-top';
            progressBar.innerHTML = '<i></i>';
            doc.body.appendChild(progressBar);
        }
        var inner = progressBar.firstChild;
        progressBar.classList.add('is-on');
        inner.style.transition = 'none';
        inner.style.width = '6%';
        requestAnimationFrame(function () {
            inner.style.transition = 'width .3s ease';
            inner.style.width = '70%';
        });
    }

    function progressDone() {
        if (!progressBar) { return; }
        var inner = progressBar.firstChild;
        inner.style.width = '100%';
        setTimeout(function () {
            progressBar.classList.remove('is-on');
            inner.style.transition = 'none';
            inner.style.width = '0';
        }, 240);
    }

    /* ------------------------------------------------------------
     * Toast 轻提示
     * ---------------------------------------------------------- */
    var ICONS = {
        success: 'M9 16.17 4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z',
        error: 'M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z',
        warning: 'M1 21h22L12 2 1 21zm12-3h-2v-2h2v2zm0-4h-2v-4h2v4z',
        info: 'M11 7h2v2h-2zm0 4h2v6h-2z'
    };

    function toastHost() {
        var host = doc.querySelector('.kit-toast-host');
        if (!host) {
            host = doc.createElement('div');
            host.className = 'kit-toast-host';
            doc.body.appendChild(host);
        }
        return host;
    }

    function dismissToast(el) {
        if (!el || el.classList.contains('is-out')) { return; }
        el.classList.add('is-out');
        setTimeout(function () {
            if (el.parentNode) { el.parentNode.removeChild(el); }
        }, 220);
    }

    function toast(type, message, timeout) {
        if (!message) { return; }
        type = type || 'info';
        var el = doc.createElement('div');
        el.className = 'kit-toast kit-toast-' + type;
        el.setAttribute('role', 'status');
        el.innerHTML = '<span class="kit-toast-icon"><svg viewBox="0 0 24 24" fill="currentColor" width="18" height="18">'
            + '<path d="' + (ICONS[type] || ICONS.info) + '"/></svg></span>'
            + '<span class="kit-toast-msg"></span>'
            + '<span class="kit-toast-close" role="button" aria-label="关闭">×</span>';
        el.querySelector('.kit-toast-msg').textContent = message;
        el.querySelector('.kit-toast-close').addEventListener('click', function () { dismissToast(el); });
        toastHost().appendChild(el);
        requestAnimationFrame(function () { el.classList.add('is-in'); });
        setTimeout(function () { dismissToast(el); }, timeout || (type === 'error' ? 5200 : 3000));
        return el;
    }

    /* 页面跳转前暂存提示，跳转后再弹出，避免"闪一下就没了" */
    function stashFlash(type, message) {
        if (!message) { return; }
        try {
            var list = JSON.parse(sessionStorage.getItem(FLASH_KEY) || '[]');
            list.push({ type: type, message: message });
            sessionStorage.setItem(FLASH_KEY, JSON.stringify(list));
        } catch (e) { /* 隐私模式下忽略 */ }
    }

    function drainFlash() {
        var list;
        try {
            list = JSON.parse(sessionStorage.getItem(FLASH_KEY) || '[]');
            sessionStorage.removeItem(FLASH_KEY);
        } catch (e) { return; }
        if (!list || !list.length) { return; }
        list.forEach(function (f, i) {
            setTimeout(function () { toast(f.type, f.message); }, i * 150);
        });
    }

    /* ------------------------------------------------------------
     * 确认弹窗
     * ---------------------------------------------------------- */
    function confirmDialog(message, options) {
        options = options || {};
        return new Promise(function (resolve) {
            var mask = doc.createElement('div');
            mask.className = 'kit-modal-mask';
            mask.innerHTML =
                '<div class="kit-modal" role="dialog" aria-modal="true">'
                + '<div class="kit-modal-title"></div>'
                + '<div class="kit-modal-body"></div>'
                + '<div class="kit-modal-foot">'
                + '<button type="button" class="kit-btn" data-act="cancel">取消</button>'
                + '<button type="button" class="kit-btn kit-btn-primary" data-act="ok"></button>'
                + '</div></div>';
            mask.querySelector('.kit-modal-title').textContent = options.title || '操作确认';
            mask.querySelector('.kit-modal-body').textContent = message;
            var okBtn = mask.querySelector('[data-act="ok"]');
            okBtn.textContent = options.okText || '确定';
            if (options.danger) { okBtn.className = 'kit-btn kit-btn-danger'; }
            doc.body.appendChild(mask);
            requestAnimationFrame(function () { mask.classList.add('is-in'); });
            okBtn.focus();

            function close(result) {
                mask.classList.remove('is-in');
                doc.removeEventListener('keydown', onKey);
                setTimeout(function () {
                    if (mask.parentNode) { mask.parentNode.removeChild(mask); }
                }, 180);
                resolve(result);
            }
            function onKey(e) {
                if (e.key === 'Escape') { close(false); }
                if (e.key === 'Enter') {
                    var cancelBtn = mask.querySelector('[data-act="cancel"]');
                    if (doc.activeElement === cancelBtn) { return; }
                    close(true);
                }
            }
            mask.querySelector('[data-act="cancel"]').addEventListener('click', function () { close(false); });
            okBtn.addEventListener('click', function () { close(true); });
            mask.addEventListener('click', function (e) {
                if (e.target === mask) { close(false); }
            });
            doc.addEventListener('keydown', onKey);
        });
    }

    /* ------------------------------------------------------------
     * 提交按钮 loading
     * ---------------------------------------------------------- */
    function setBusy(btn, busy) {
        if (!btn) { return; }
        if (busy) {
            if (btn.getAttribute('data-busy') === '1') { return; }
            btn.setAttribute('data-busy', '1');
            btn.classList.add('is-busy');
            if (!btn.disabled) {
                btn.disabled = true;
                btn.setAttribute('data-busy-disabled', '1');
            }
        } else {
            btn.removeAttribute('data-busy');
            btn.classList.remove('is-busy');
            if (btn.getAttribute('data-busy-disabled') === '1') {
                btn.removeAttribute('data-busy-disabled');
                btn.disabled = false;
            }
        }
    }

    /* ------------------------------------------------------------
     * 列表区域局部刷新（无闪烁、保留滚动位置）
     * ---------------------------------------------------------- */
    var listBusy = false;
    var pendingList = null;    // 忙碌期间收到的最新请求，完成后补发
    var currentListUrl = location.pathname + location.search;

    function listRegions() {
        return doc.querySelectorAll(LIST_SELECTORS.join(','));
    }

    function refreshList(url, options) {
        options = options || {};
        if (listBusy) {
            pendingList = { url: url, options: options };
            return Promise.resolve(false);
        }
        if (!listRegions().length) {
            location.assign(url);
            return Promise.resolve(false);
        }
        listBusy = true;
        Array.prototype.forEach.call(listRegions(), function (el) { el.classList.add('is-loading'); });
        progressStart();

        return fetch(url, {
            headers: { 'Accept': 'text/html' },
            credentials: 'same-origin'
        }).then(function (res) {
            if (!res.ok) { throw new Error('HTTP ' + res.status); }
            return res.text();
        }).then(function (html) {
            var next = new DOMParser().parseFromString(html, 'text/html');
            var patched = 0;
            LIST_SELECTORS.forEach(function (sel) {
                var current = doc.querySelector(sel);
                if (!current) { return; }
                var incoming = next.querySelector(sel);
                if (incoming) {
                    current.replaceWith(incoming);
                } else {
                    current.remove();
                }
                patched++;
            });
            if (!patched) { throw new Error('未找到可刷新区域'); }
            if (next.title) { doc.title = next.title; }
            // 本次 GET 中服务端产生的闪存提示（如流转失败原因），用 Toast 呈现
            Array.prototype.forEach.call(next.querySelectorAll('[data-flash-alert]'), function (el, i) {
                var tone = el.getAttribute('data-flash-alert') || 'info';
                setTimeout(function () { toast(tone, el.textContent.trim()); }, i * 150);
            });
            // 新换上的图表节点需要重新绑定悬停提示
            initCharts(doc);
            initDropdowns(doc);
            syncFilterForm(url);
            try { var u = new URL(url, location.href); currentListUrl = u.pathname + u.search; } catch (e) { /* ignore */ }
            doc.dispatchEvent(new CustomEvent('uikit:list-refreshed', { detail: { url: url } }));
            // 翻页/切换视图产生新的历史记录；筛选条件变化只覆盖当前记录，
            // 避免边打字边堆叠历史，导致"后退"要按十几次
            if (options.replace) {
                history.replaceState({ list: url }, '', url);
            } else if (options.push !== false) {
                history.pushState({ list: url }, '', url);
            }
            return true;
        }).catch(function () {
            // 任何异常都退回完整页面加载，保证功能可用
            location.assign(url);
            return false;
        }).then(function (result) {
            listBusy = false;
            progressDone();
            if (pendingList) {
                var next = pendingList;
                pendingList = null;
                return refreshList(next.url, next.options);
            }
            return result;
        });
    }

    /* 地址变化后回填筛选表单，保证隐藏字段与当前结果一致
     * （如点击「状态」快捷筛选后，再改其他条件不会带上旧状态） */
    function syncFilterForm(url) {
        var forms = doc.querySelectorAll('form[data-autosubmit]');
        if (!forms.length) { return; }
        var params = new URL(url, location.href).searchParams;
        Array.prototype.forEach.call(forms, function (form) {
            Array.prototype.forEach.call(form.elements, function (el) {
                if (!el.name || el.type === 'submit' || el.type === 'button' || el.type === 'file') { return; }
                if (el.type === 'checkbox' || el.type === 'radio') {
                    el.checked = params.getAll(el.name).indexOf(el.value) !== -1;
                    return;
                }
                if (el.tagName === 'SELECT' && el.multiple) {
                    var values = params.getAll(el.name);
                    Array.prototype.forEach.call(el.options, function (option) {
                        option.selected = values.indexOf(option.value) !== -1;
                    });
                    return;
                }
                if (doc.activeElement === el) { return; }
                el.value = params.get(el.name) || '';
            });
            // 表单值回填后重算归属地联动，保证下拉显示与地址栏一致
            syncAreaSelect(form);
        });
    }

    /* ------------------------------------------------------------
     * 归属地「省份 / 城市」联动
     *
     * 城市下拉由服务端一次性渲染全部选项（按省份分组），这里只负责按当前省份
     * 显隐，切换省份不需要再请求一次城市列表，也就不会打断连续筛选的节奏。
     * ---------------------------------------------------------- */
    function syncAreaSelect(form) {
        if (!form || !form.querySelector) { return; }
        var province = form.querySelector('select[data-area-province]');
        var city = form.querySelector('select[data-area-city]');
        if (!province || !city) { return; }

        var current = province.value;
        var selected = city.value;
        var keepSelected = false;

        Array.prototype.forEach.call(city.options, function (option) {
            var group = option.getAttribute('data-area-group');
            // 不带分组的「全部」选项始终保留
            var visible = group === null || (current !== '' && group === current);
            option.hidden = !visible;
            option.disabled = !visible;
            if (visible && option.value !== '' && option.value === selected) {
                keepSelected = true;
            }
        });

        Array.prototype.forEach.call(city.querySelectorAll('optgroup'), function (group) {
            var visible = current !== '' && group.getAttribute('data-area-group') === current;
            group.hidden = !visible;
            group.disabled = !visible;
        });

        if (current === '') {
            // 没选省份就谈不上城市
            city.value = '';
            city.disabled = true;
            city.title = '请先选择省份';
            return;
        }

        city.disabled = false;
        city.title = '';
        // 已选城市不属于新省份时一并清空，避免「省份=山东、城市=杭州」这种矛盾组合
        if (selected !== '' && !keepSelected) {
            city.value = '';
        }
    }

    /* 把筛选表单序列化成查询串（丢弃空值与 page） */
    function formUrl(form) {
        var data = new FormData(form);
        var params = new URLSearchParams();
        data.forEach(function (value, key) {
            if (key === 'page' || key === '_token') { return; }
            if (typeof value === 'string' && value.trim() === '') { return; }
            params.append(key, value);
        });
        var qs = params.toString();
        return (form.getAttribute('action') || location.pathname) + (qs ? '?' + qs : '');
    }

    /* ------------------------------------------------------------
     * 字段级校验错误
     *
     * 服务端返回的是「字段 => 提示」，这里把它落到对应控件上：
     * 只弹一句合并后的提示，用户根本看不出是哪个字段没过校验，
     * 就会出现「我明明填了却说没填」的困惑。
     * ---------------------------------------------------------- */
    function loginUrl() {
        var meta = doc.querySelector('meta[name="login-url"]');
        return meta ? meta.getAttribute('content') : '/login';
    }

    function isLoginUrl(url) {
        try {
            return new URL(url, location.href).pathname === new URL(loginUrl(), location.href).pathname;
        } catch (e) {
            return false;
        }
    }

    function clearFieldErrors(form) {
        Array.prototype.forEach.call(form.querySelectorAll('.is-invalid'), function (el) {
            el.classList.remove('is-invalid');
        });
        Array.prototype.forEach.call(form.querySelectorAll('[data-field-error]'), function (el) {
            el.remove();
        });
    }

    function showFieldErrors(form, errors) {
        if (!errors || Object.prototype.toString.call(errors) !== '[object Object]') {
            return false;    // 数组形式的错误无法定位字段，只走 Toast
        }
        var first = null;

        Object.keys(errors).forEach(function (name) {
            var el = form.querySelector('[name="' + name.replace(/"/g, '\\"') + '"]');
            if (!el) { return; }
            el.classList.add('is-invalid');

            var box = doc.createElement('div');
            box.className = 'kit-form-error';
            box.setAttribute('data-field-error', '1');
            box.textContent = errors[name];

            var holder = el.closest ? el.closest('.kit-form-group') : null;
            if (holder) {
                holder.appendChild(box);
            } else if (el.insertAdjacentElement) {
                el.insertAdjacentElement('afterend', box);
            }

            if (!first) { first = el; }
        });

        if (first) {
            // 滚动并聚焦到第一个出错的字段，用户一眼就能看到要改哪里
            if (first.scrollIntoView) { first.scrollIntoView({ block: 'center', behavior: 'smooth' }); }
            if (first.focus) {
                try { first.focus({ preventScroll: true }); } catch (e) { first.focus(); }
            }
            return true;
        }
        return false;
    }

    /* ------------------------------------------------------------
     * 图表悬停提示
     *
     * 显隐完全交给 CSS（:hover / :focus-visible），脚本只补一件事：
     * 靠近图表左右边缘时把浮层往回收，避免贴边的点提示被裁掉或溢出。
     * 这样即使脚本没跑起来，鼠标悬停依然能看到数值。
     * ---------------------------------------------------------- */
    function positionChartTip(col) {
        var tip = col.querySelector('.kit-chart-tip');
        if (!tip || !tip.offsetWidth) { return; }

        var plot = col.closest ? col.closest('[data-chart]') : null;
        if (!plot) { return; }

        var colRect = col.getBoundingClientRect();

        // 垂直方向：图表贴着视口顶部时上方放不下，翻到列下方显示
        if (colRect.top - tip.offsetHeight - 12 < 0) {
            tip.classList.add('is-below');
        } else {
            tip.classList.remove('is-below');
        }

        // 水平方向：靠近图表左右边缘时把浮层往回收，避免溢出
        var plotRect = plot.getBoundingClientRect();
        var half     = tip.offsetWidth / 2;
        var center   = colRect.left + colRect.width / 2;
        var min      = plotRect.left + half + 4;
        var max      = plotRect.right - half - 4;
        // 图表太窄放不下时保持居中，不做收敛
        var target   = max > min ? Math.min(Math.max(center, min), max) : center;

        tip.style.left = (target - colRect.left) + 'px';
    }

    function initCharts(root) {
        var scope = root && root.querySelectorAll ? root : doc;
        Array.prototype.forEach.call(scope.querySelectorAll('.kit-chart-hit'), function (col) {
            if (col.getAttribute('data-chart-bound') === '1') { return; }
            col.setAttribute('data-chart-bound', '1');

            var show = function () {
                col.classList.add('is-active');
                positionChartTip(col);
            };
            var hide = function () { col.classList.remove('is-active'); };

            col.addEventListener('mouseenter', show);
            col.addEventListener('mouseleave', hide);
            col.addEventListener('focus', show);
            col.addEventListener('blur', hide);
        });
    }

    /* 窗口尺寸变化时，正在展示的浮层要重新收敛位置 */
    window.addEventListener('resize', function () {
        Array.prototype.forEach.call(doc.querySelectorAll('.kit-chart-hit.is-active'), positionChartTip);
    });

    /* ------------------------------------------------------------
     * 无刷新提交
     * ---------------------------------------------------------- */
    function sendForm(form, submitter) {
        var mode = form.getAttribute('data-ajax') || 'redirect';
        var btn = submitter || form.querySelector('button[type="submit"]');
        // 按钮可通过 formaction 覆盖表单默认地址（如"删除角色"按钮）
        var action = (btn && btn.getAttribute && btn.getAttribute('formaction')) || form.action;
        clearFieldErrors(form);
        setBusy(btn, true);
        progressStart();

        return fetch(action, {
            method: (form.getAttribute('method') || 'POST').toUpperCase(),
            body: new FormData(form),
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            },
            credentials: 'same-origin'
        }).then(function (res) {
            // 401/419 说明登录态已失效（会话被回收、页面放太久），
            // 这类响应不带 ok 字段，必须单独识别，否则只会停原地报「操作失败」
            if (res.status === 401 || res.status === 419) {
                return res.json().catch(function () { return null; }).then(function (payload) {
                    return {
                        __reauth: true,
                        message: (payload && (payload.message || payload.error)) || ''
                    };
                });
            }
            return res.json().catch(function () { return null; });
        }).then(function (data) {
            setBusy(btn, false);
            // 局部刷新模式下进度条交给 refreshList 收尾，避免进度条闪回
            if (!data || !data.ok || mode !== 'list') { progressDone(); }

            if (data && data.__reauth) {
                stashFlash('warning', data.message || '登录状态已失效，请重新登录');
                location.replace(loginUrl());
                return;
            }

            if (!data) {
                // 非 JSON 响应（例如调试页 / 500）：不能重新提交，服务端可能已写入数据
                toast('error', '服务器返回异常，请刷新页面确认操作结果后再重试');
                return;
            }

            if (data.ok) {
                if (data.message) {
                    if (mode === 'list' || mode === 'stay') {
                        toast('success', data.message);
                    } else {
                        stashFlash('success', data.message);
                    }
                }
                if (mode === 'stay') { return; }
                if (mode === 'list') {
                    return refreshList(location.href, { push: false });
                }
                if (mode === 'reload') {
                    location.reload();
                    return;
                }
                var target = data.redirect || location.href;
                // 退出登录这类跳登录页的场景用 replace：否则「后退」又能回到已退出的页面
                if (isLoginUrl(target)) {
                    location.replace(target);
                } else {
                    location.assign(target);
                }
                return;
            }

            var marked = showFieldErrors(form, data.errors);
            toast('error', data.message || '操作失败，请稍后重试');
            if (!marked) {
                // 定位不到具体字段时，抖动整个表单给出反馈
                form.classList.add('is-shake');
                setTimeout(function () { form.classList.remove('is-shake'); }, 420);
            }
        }).catch(function () {
            setBusy(btn, false);
            progressDone();
            toast('error', '网络异常，请检查连接后重试');
        });
    }

    /* ------------------------------------------------------------
     * 事件绑定（全部使用委托，局部刷新后依然生效）
     * ---------------------------------------------------------- */

    /* 1. 确认弹窗（捕获阶段，先于 data-ajax 与原生 onsubmit）
     *    支持写在 <form> 上，也支持写在具体提交按钮上（同一表单多种动作） */
    doc.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form || form.tagName !== 'FORM') { return; }
        if (form.getAttribute('data-confirmed') === '1') {
            form.removeAttribute('data-confirmed');
            return;
        }

        var submitter = e.submitter || null;
        var attr = function (name) {
            if (submitter && submitter.hasAttribute(name)) { return submitter.getAttribute(name); }
            return form.getAttribute(name);
        };
        var message = attr('data-confirm');
        if (!message) { return; }
        var hasFlag = function (name) {
            return (submitter && submitter.hasAttribute(name)) || form.hasAttribute(name);
        };

        e.preventDefault();
        e.stopPropagation();
        confirmDialog(message, {
            title: attr('data-confirm-title') || '操作确认',
            okText: attr('data-confirm-ok') || '确定',
            danger: hasFlag('data-confirm-danger')
        }).then(function (ok) {
            if (!ok) { return; }
            form.setAttribute('data-confirmed', '1');
            if (form.getAttribute('onsubmit')) { form.removeAttribute('onsubmit'); }
            if (submitter && submitter.getAttribute('onclick')) { submitter.removeAttribute('onclick'); }
            if (submitter) {
                form.requestSubmit(submitter);
            } else {
                form.requestSubmit();
            }
            // 校验未通过时不会触发 submit，需主动清除标记，避免下次跳过确认
            form.removeAttribute('data-confirmed');
        });
    }, true);

    /* 2. 无刷新提交 */
    doc.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form || form.tagName !== 'FORM') { return; }
        if (!form.hasAttribute('data-ajax')) { return; }
        e.preventDefault();
        sendForm(form, e.submitter);
    });

    /* 3. 筛选表单的「查询」按钮同样走局部刷新 */
    doc.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form || form.tagName !== 'FORM' || !form.hasAttribute('data-autosubmit')) { return; }
        e.preventDefault();
        refreshList(formUrl(form), { replace: true });
    });

    /* 4. 传统提交：给出按钮 loading 与顶部进度反馈 */
    doc.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form || form.tagName !== 'FORM') { return; }
        if (form.hasAttribute('data-ajax') || form.hasAttribute('data-autosubmit')) { return; }
        setBusy(e.submitter || form.querySelector('button[type="submit"]'), true);
        progressStart();
    });

    /* 5. 筛选表单自动查询 */
    var debounceTimers = new WeakMap();

    function scheduleListRefresh(form) {
        clearTimeout(debounceTimers.get(form));
        debounceTimers.set(form, setTimeout(function () {
            refreshList(formUrl(form), { replace: true });
        }, 260));
    }

    doc.addEventListener('change', function (e) {
        var form = e.target.closest ? e.target.closest('form[data-autosubmit]') : null;
        if (!form) { return; }
        if (e.target.matches && e.target.matches('input[type="search"], input[type="text"], input[type="number"]')) { return; }
        // 省份变化时先按新省份收敛城市，再发起查询，避免带上自相矛盾的城市条件
        if (e.target.hasAttribute && e.target.hasAttribute('data-area-province')) {
            syncAreaSelect(form);
        }
        scheduleListRefresh(form);
    });

    doc.addEventListener('input', function (e) {
        var form = e.target.closest ? e.target.closest('form[data-autosubmit]') : null;
        if (!form) { return; }
        if (!e.target.matches || !e.target.matches('input[type="search"], input[type="text"]')) { return; }
        clearTimeout(debounceTimers.get(form));
        debounceTimers.set(form, setTimeout(function () {
            refreshList(formUrl(form), { replace: true });
        }, 520));
    });

    /* 5.5 全选/全不选：点击带 data-check-all="选择器" 的复选框时，
     * 批量勾选 / 取消匹配到的复选框（如列表的批量操作勾选列） */
    doc.addEventListener('change', function (e) {
        var el = e.target;
        if (!el.matches || !el.matches('input[data-check-all]')) { return; }
        var selector = el.getAttribute('data-check-all');
        if (!selector) { return; }
        Array.prototype.forEach.call(doc.querySelectorAll(selector), function (box) {
            if (!box.disabled) { box.checked = el.checked; }
        });
    });

    /* 6. 列表区域内的同页链接（状态切换 / 分页 / 重置）改为局部刷新 */
    doc.addEventListener('click', function (e) {
        var link = e.target.closest ? e.target.closest('a[href]') : null;
        if (!link) { return; }
        if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) { return; }
        if (link.target && link.target !== '_self') { return; }
        if (link.hasAttribute('download') || link.hasAttribute('data-no-ajax')) { return; }
        if (link.getAttribute('href').charAt(0) === '#') { return; }

        var url;
        try { url = new URL(link.href, location.href); } catch (err) { return; }
        if (url.origin !== location.origin) { return; }

        if (link.closest(LIST_SELECTORS.join(',')) && url.pathname === location.pathname) {
            e.preventDefault();
            refreshList(url.href);
            return;
        }
        progressStart();
    });

    /* 7. 浏览器前进 / 后退 */
    window.addEventListener('popstate', function () {
        // 仅 hash 变化（页内锚点）不需要刷新列表
        if (location.pathname + location.search === currentListUrl) { return; }
        refreshList(location.href, { push: false });
    });

    /* ------------------------------------------------------------
     * 初始化
     * ---------------------------------------------------------- */
    window.UIKit = {
        toast: toast,
        confirm: confirmDialog,
        refreshList: refreshList,
        progress: { start: progressStart, done: progressDone }
    };
    // 兼容旧调用名
    window.CRM = window.UIKit;

    /* ------------------------------------------------------------
     * 下拉菜单
     * 结构：.kit-dropdown[data-dropdown]
     *         > .kit-dropdown-toggle（通常是个 .kit-btn）
     *         + .kit-dropdown-menu
     * 开合用 .is-open；脚本缺席时 CSS 的 :focus-within 兜底，键盘仍可操作
     * ------------------------------------------------------------ */
    function setDropdown(dd, open) {
        dd.classList.toggle('is-open', open);
        var toggle = dd.querySelector('.kit-dropdown-toggle');
        if (toggle) {
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
    }

    function initDropdowns(root) {
        Array.prototype.forEach.call(root.querySelectorAll('[data-dropdown]'), function (dd) {
            var toggle = dd.querySelector('.kit-dropdown-toggle');
            if (!toggle) { return; }
            if (dd.getAttribute('data-dd-bound') === '1') { return; }
            dd.setAttribute('data-dd-bound', '1');

            setDropdown(dd, dd.classList.contains('is-open'));
            toggle.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();   // 别让下面的「点空白处」监听立刻又关掉
                setDropdown(dd, !dd.classList.contains('is-open'));
            });
            // 选中菜单项后收起；需要保持展开的项加 data-keep-open
            dd.addEventListener('click', function (e) {
                var item = e.target.closest ? e.target.closest('.kit-dropdown-item') : null;
                if (item && !item.hasAttribute('data-keep-open')) {
                    setDropdown(dd, false);
                }
            });
        });
    }

    function closeAllDropdowns(except) {
        Array.prototype.forEach.call(doc.querySelectorAll('[data-dropdown].is-open'), function (dd) {
            if (dd !== except) { setDropdown(dd, false); }
        });
    }

    doc.addEventListener('click', function (e) {
        Array.prototype.forEach.call(doc.querySelectorAll('[data-dropdown].is-open'), function (dd) {
            if (!dd.contains(e.target)) { setDropdown(dd, false); }
        });
    });
    doc.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { closeAllDropdowns(null); }
    });

    function init() {
        drainFlash();

        // 下拉菜单
        initDropdowns(doc);

        // 归属地「省份 / 城市」联动初始状态
        Array.prototype.forEach.call(doc.querySelectorAll('form[data-autosubmit]'), syncAreaSelect);

        // 图表悬停提示
        initCharts(doc);

        // 服务端已渲染的提示，统一收敛成 Toast 并带自动消失
        Array.prototype.forEach.call(doc.querySelectorAll('[data-flash-alert]'), function (el, i) {
            var type = el.getAttribute('data-flash-alert') || 'info';
            var text = el.textContent.trim();
            el.remove();
            setTimeout(function () { toast(type, text); }, i * 150);
        });
    }

    if (doc.readyState === 'loading') {
        doc.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
