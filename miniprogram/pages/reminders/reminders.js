const api = require('../../utils/api');

Page({
  data: {
    tab: 'today',
    due: { total: 0, items: [] },
    overdue: { total: 0, items: [] },
    stalled: { total: 0, items: [] },
    list: [],
  },

  onLoad(options) {
    if (options && options.tab) {
      this.setData({ tab: options.tab });
    }
  },

  onShow() {
    if (!api.getToken()) {
      wx.reLaunch({ url: '/pages/login/login' });
      return;
    }
    this.fetch();
  },

  onPullDownRefresh() {
    this.fetch().then(() => wx.stopPullDownRefresh());
  },

  fetch() {
    return api
      .request('/api/reminders')
      .then((res) => {
        this.setData({
          due: res.due_today,
          overdue: res.overdue,
          stalled: res.stalled,
        });
        this.syncList();
      })
      .catch((err) => wx.showToast({ title: err.message || '加载失败', icon: 'none' }));
  },

  syncList() {
    const { tab, due, overdue, stalled } = this.data;
    this.setData({
      list: tab === 'today' ? due.items : tab === 'overdue' ? overdue.items : stalled.items,
    });
  },

  onTab(e) {
    this.setData({ tab: e.currentTarget.dataset.tab });
    this.syncList();
  },

  goDetail(e) {
    wx.navigateTo({ url: '/pages/customer-detail/customer-detail?id=' + e.currentTarget.dataset.id });
  },
});
