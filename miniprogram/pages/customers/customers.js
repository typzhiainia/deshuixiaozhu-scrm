const api = require('../../utils/api');

const STATUS_CHIPS = [
  { key: '', label: '全部' },
  { key: 'new', label: '新客资' },
  { key: 'following', label: '跟进中' },
  { key: 'intent', label: '意向客户' },
  { key: 'deal', label: '已成交' },
  { key: 'invalid', label: '无效' },
  { key: 'pool', label: '公海池' },
];

Page({
  data: {
    items: [],
    keyword: '',
    activeStatus: '',
    statusChips: STATUS_CHIPS,
    total: 0,
    page: 1,
    pages: 1,
    loading: false,
  },

  onLoad(options) {
    if (options && options.scope === 'pool') {
      this.setData({ activeStatus: 'pool' });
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

  buildQuery() {
    const { keyword, activeStatus, page } = this.data;
    const params = ['per_page=20', 'page=' + page];
    if (keyword.trim()) params.push('keyword=' + encodeURIComponent(keyword.trim()));
    if (activeStatus) params.push('status=' + activeStatus);
    return params.join('&');
  },

  fetch() {
    this.setData({ loading: true });
    return api
      .request('/api/customers?' + this.buildQuery())
      .then((res) => {
        this.setData({
          items: res.items,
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

  onKeyword(e) {
    this.setData({ keyword: e.detail.value });
  },

  onSearch() {
    this.setData({ page: 1 }, () => this.fetch());
  },

  onChip(e) {
    this.setData({ activeStatus: e.currentTarget.dataset.key, page: 1 }, () => this.fetch());
  },

  onPrevPage() {
    if (this.data.page <= 1) return;
    this.setData({ page: this.data.page - 1 }, () => this.fetch());
  },

  onNextPage() {
    if (this.data.page >= this.data.pages) return;
    this.setData({ page: this.data.page + 1 }, () => this.fetch());
  },

  goDetail(e) {
    wx.navigateTo({ url: '/pages/customer-detail/customer-detail?id=' + e.currentTarget.dataset.id });
  },

  goImport() {
    wx.navigateTo({ url: '/pages/import/import' });
  },

  noop() {},
});
