const api = require('../../utils/api');

Page({
  data: {
    realName: '',
    scopeLabel: '',
    stats: {},
  },

  onShow() {
    if (!api.getToken()) {
      wx.reLaunch({ url: '/pages/login/login' });
      return;
    }
    const user = wx.getStorageSync('user') || {};
    const scopeNames = { all: '全部数据', dept: '本部门', self: '本人' };
    this.setData({
      realName: user.real_name || '',
      scopeLabel: scopeNames[user.scope] || user.scope || '',
    });
    this.fetch();
  },

  onPullDownRefresh() {
    this.fetch().then(() => wx.stopPullDownRefresh());
  },

  fetch() {
    return api
      .request('/api/dashboard')
      .then((res) => this.setData({ stats: res.stats }))
      .catch((err) => wx.showToast({ title: err.message || '加载失败', icon: 'none' }));
  },

  goCustomers() { wx.navigateTo({ url: '/pages/customers/customers' }); },
  goReminders() { wx.navigateTo({ url: '/pages/reminders/reminders' }); },
  goFollowups() { wx.navigateTo({ url: '/pages/followups/followups' }); },
  goImport() { wx.navigateTo({ url: '/pages/import/import' }); },
  goReports() { wx.navigateTo({ url: '/pages/reports/reports' }); },
  goProfile() { wx.navigateTo({ url: '/pages/profile/profile' }); },
  goPool() {
    wx.navigateTo({ url: '/pages/customers/customers?scope=pool' });
  },
});
