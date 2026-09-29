const api = require('../../utils/api');

Page({
  data: {
    items: [],
    keyword: '',
    page: 1,
    pages: 1,
    total: 0,
    loading: false,
    loadingMore: false,
  },

  onShow() {
    if (!api.getToken()) {
      wx.reLaunch({ url: '/pages/login/login' });
      return;
    }
    this.refresh();
  },

  onPullDownRefresh() {
    this.refresh().then(() => wx.stopPullDownRefresh());
  },

  onReachBottom() {
    if (this.data.loadingMore || this.data.page >= this.data.pages) return;
    this.setData({ loadingMore: true, page: this.data.page + 1 });
    this.fetch().then(() => this.setData({ loadingMore: false }));
  },

  refresh() {
    this.setData({ page: 1, items: [] });
    return this.fetch();
  },

  fetch() {
    this.setData({ loading: true });
    const params = ['page=' + this.data.page, 'per_page=20'];
    if (this.data.keyword.trim()) {
      params.push('keyword=' + encodeURIComponent(this.data.keyword.trim()));
    }
    return api
      .request('/api/followups?' + params.join('&'))
      .then((res) => {
        this.setData({
          items: this.data.items.concat(res.items),
          total: res.total,
          page: res.page,
          pages: res.pages,
          loading: false,
        });
      })
      .catch((err) => {
        this.setData({ loading: false });
        wx.showToast({ title: err.message || '加载失败', icon: 'none' });
      });
  },

  onKeyword(e) { this.setData({ keyword: e.detail.value }); },
  onSearch() { this.refresh(); },

  goDetail(e) {
    wx.navigateTo({ url: '/pages/customer-detail/customer-detail?id=' + e.currentTarget.dataset.id });
  },
});
