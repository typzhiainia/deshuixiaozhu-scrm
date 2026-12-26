const api = require('../../utils/api');

Page({
  data: {
    id: 0,
    c: null,
    overdue: false,
    perms: {},
    nextStatuses: [],
    followups: [],
    logs: [],
    options: { follow_types: [], intents: [], priorities: [], statuses: [] },
    // 新增跟进表单
    followType: '',
    followIntentIndex: -1,
    followStatusIndex: -1,
    nextFollowDate: '',
    content: '',
    // 流转
    showDealAmount: false,
    showRemark: false,
    pendingStatus: '',
    dealAmount: '',
    remark: '',
    // 归属
    users: [],
    userNames: [],
    assignIndex: -1,
    acting: false,
    submitting: false,
  },

  onLoad(options) {
    this.setData({ id: Number(options.id) });
  },

  onShow() {
    if (!api.getToken()) {
      wx.reLaunch({ url: '/pages/login/login' });
      return;
    }
    this.fetch();
  },

  fetch() {
    api
      .request('/api/customers/' + this.data.id)
      .then((res) => {
        const c = res.customer;
        const intentLabels = ['不更新'].concat(res.options.intents.map((i) => i.label));
        const statusLabels = ['保持当前'].concat(res.next_statuses.map((s) => s.label));
        this.setData({
          c,
          overdue: !!(c.next_follow_at && new Date(c.next_follow_at.replace(/-/g, '/')) < new Date()),
          perms: res.permissions,
          nextStatuses: res.next_statuses,
          followups: res.followups,
          logs: res.logs,
          options: res.options,
          intentLabels,
          statusLabels,
          acting: false,
        });
        if (res.permissions.assign || res.permissions.claim) {
          this.loadUsers();
        }
      })
      .catch((err) => {
        wx.showToast({ title: err.message || '加载失败', icon: 'none' });
        setTimeout(() => wx.navigateBack(), 1500);
      });
  },

  loadUsers() {
    api
      .request('/api/users/assignable')
      .then((res) => {
        this.setData({
          users: res.users,
          userNames: res.users.map((u) => u.name),
        });
      })
      .catch(() => {});
  },

  callPhone() {
    const phone = this.data.c && this.data.c.phone;
    if (phone) wx.makePhoneCall({ phoneNumber: phone });
  },

  // ---- 新增跟进 ----
  onContent(e) { this.setData({ content: e.detail.value }); },
  onFollowType(e) { this.setData({ followType: this.data.options.follow_types[e.detail.value] }); },
  onFollowIntent(e) {
    const i = Number(e.detail.value);
    this.setData({
      followIntentIndex: i,
      followIntentLabel: i === 0 ? '不更新' : this.data.intentLabels[i],
    });
  },
  onFollowStatus(e) {
    const i = Number(e.detail.value);
    this.setData({
      followStatusIndex: i,
      followStatusLabel: i === 0 ? '保持当前' : this.data.statusLabels[i],
    });
  },
  onNextFollow(e) { this.setData({ nextFollowDate: e.detail.value }); },

  onSaveFollow() {
    const { content, submitting, followType, options, followIntentIndex, nextStatuses, followStatusIndex, nextFollowDate } = this.data;
    if (submitting || content.trim().length < 2) return;

    const data = { content: content.trim(), follow_type: followType };
    if (followIntentIndex > 0) {
      const intent = options.intents[followIntentIndex - 1];
      if (intent) data.intent = intent.key;
    }
    if (followStatusIndex > 0) data.status_after = nextStatuses[followStatusIndex - 1].key;
    if (nextFollowDate) data.next_follow_at = nextFollowDate + ' 18:00:00';

    this.setData({ submitting: true });
    api
      .request('/api/customers/' + this.data.id + '/followups', { method: 'POST', data })
      .then((res) => {
        wx.showToast({ title: res.message || '已保存', icon: 'success' });
        this.setData({
          content: '', followIntentIndex: -1, followIntentLabel: '',
          followStatusIndex: -1, followStatusLabel: '', nextFollowDate: '',
          submitting: false,
        });
        this.fetch();
      })
      .catch((err) => {
        this.setData({ submitting: false });
        wx.showModal({ title: '保存失败', content: err.message || '', showCancel: false });
      });
  },

  // ---- 状态流转 ----
  onStatusTap(e) {
    const key = e.currentTarget.dataset.key;
    const label = e.currentTarget.dataset.label;
    if (key === 'deal' && this.data.perms.deal) {
      this.setData({ showDealAmount: !this.data.showDealAmount, showRemark: false, pendingStatus: key });
      return;
    }
    wx.showModal({
      title: '确认流转',
      content: '确认将状态流转为「' + label + '」？',
      success: (res) => {
        if (res.confirm) this.doChangeStatus(key, null, '');
      },
    });
  },

  onDealAmount(e) { this.setData({ dealAmount: e.detail.value }); },
  onRemark(e) { this.setData({ remark: e.detail.value }); },
  onConfirmDeal() {
    this.doChangeStatus('deal', this.data.dealAmount || null, '');
  },

  doChangeStatus(status, dealAmount, remark) {
    this.setData({ acting: true });
    const data = { status, remark };
    if (dealAmount !== null && dealAmount !== '') data.deal_amount = dealAmount;
    api
      .request('/api/customers/' + this.data.id + '/status', { method: 'POST', data })
      .then((res) => {
        wx.showToast({ title: res.message || '已更新', icon: 'success' });
        this.setData({ acting: false, showDealAmount: false, showRemark: false, pendingStatus: '', dealAmount: '', remark: '' });
        this.fetch();
      })
      .catch((err) => {
        this.setData({ acting: false });
        wx.showModal({ title: '流转失败', content: err.message || '', showCancel: false });
      });
  },

  // ---- 优先级 ----
  onPriority(e) {
    this.setData({ acting: true });
    api
      .request('/api/customers/' + this.data.id + '/priority', {
        method: 'POST',
        data: { priority: e.currentTarget.dataset.key },
      })
      .then(() => { this.setData({ acting: false }); this.fetch(); })
      .catch((err) => {
        this.setData({ acting: false });
        wx.showToast({ title: err.message || '操作失败', icon: 'none' });
      });
  },

  // ---- 领取 / 分配 / 回收 ----
  onClaim() {
    this.setData({ acting: true });
    api
      .request('/api/customers/' + this.data.id + '/claim', { method: 'POST' })
      .then((res) => { wx.showToast({ title: res.message, icon: 'success' }); this.fetch(); })
      .catch((err) => { this.setData({ acting: false }); wx.showToast({ title: err.message, icon: 'none' }); });
  },

  onAssignUser(e) {
    const index = Number(e.detail.value);
    const user = this.data.users[index];
    if (!user) return;
    this.setData({ assignIndex: index, acting: true });
    api
      .request('/api/customers/' + this.data.id + '/assign', {
        method: 'POST',
        data: { assigned_to: user.id },
      })
      .then((res) => {
        wx.showToast({ title: res.message, icon: 'success' });
        this.setData({ assignIndex: -1 });
        this.fetch();
      })
      .catch((err) => {
        this.setData({ acting: false, assignIndex: -1 });
        wx.showModal({ title: '分配失败', content: err.message || '', showCancel: false });
      });
  },

  onRecycle() {
    wx.showModal({
      title: '确认回收',
      content: '该客资将回到公海池，确认操作？',
      confirmColor: '#d93025',
      success: (res) => {
        if (!res.confirm) return;
        this.setData({ acting: true });
        api
          .request('/api/customers/' + this.data.id + '/recycle', { method: 'POST', data: {} })
          .then(() => {
            wx.showToast({ title: '已回收', icon: 'success' });
            this.fetch();
          })
          .catch((err) => {
            this.setData({ acting: false });
            wx.showToast({ title: err.message, icon: 'none' });
          });
      },
    });
  },
});
