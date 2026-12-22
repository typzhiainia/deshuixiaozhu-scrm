const api = require('../../utils/api');

Page({
  data: {
    total: 0,
    dealCount: 0,
    dealAmount: '0',
    conversion: 0,
    statusRows: [],
    performance: [],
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
      .request('/api/reports')
      .then((res) => {
        const total = res.total || 0;
        const statusRows = Object.keys(res.status_summary || {}).map((key) => {
          const meta = (res.statuses || []).find((s) => s.key === key) || { label: key };
          const count = res.status_summary[key];
          return {
            key,
            label: meta.label,
            count,
            percent: total > 0 ? Math.round((count / total) * 1000) / 10 : 0,
          };
        });
        this.setData({
          total,
          dealCount: res.deal_count,
          dealAmount: Number(res.deal_amount || 0).toLocaleString(),
          conversion: res.conversion,
          statusRows,
          performance: res.performance,
        });
      })
      .catch((err) => wx.showToast({ title: err.message || '加载失败', icon: 'none' }));
  },
});
