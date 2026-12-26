const api = require('../../utils/api');

Page({
  data: {
    username: '',
    password: '',
    canSubmit: false,
    loading: false,
    error: '',
  },

  syncCanSubmit() {
    const { username, password, loading } = this.data;
    this.setData({ canSubmit: !loading && !!username.trim() && !!password });
  },

  onUsername(e) {
    this.setData({ username: e.detail.value, error: '' });
    this.syncCanSubmit();
  },

  onPassword(e) {
    this.setData({ password: e.detail.value, error: '' });
    this.syncCanSubmit();
  },

  onLogin() {
    const { username, password, loading, canSubmit } = this.data;
    if (loading || !canSubmit) return;

    this.setData({ loading: true, error: '', canSubmit: false });
    api
      .request('/api/login', {
        method: 'POST',
        data: { username: username.trim(), password },
        auth: false,
      })
      .then((res) => {
        api.setToken(res.token);
        wx.setStorageSync('permissions', res.permissions || {});
        wx.setStorageSync('user', res.user || {});
        wx.showToast({ title: '欢迎，' + res.user.real_name, icon: 'none' });
        wx.reLaunch({ url: '/pages/dashboard/dashboard' });
      })
      .catch((err) => {
        this.setData({ error: err.message || '登录失败，请稍后再试', loading: false });
      })
      .then(() => this.syncCanSubmit());
  },
});
