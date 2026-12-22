const api = require('../../utils/api');

Page({
  data: {
    user: {},
    avatarChar: '',
    oldPassword: '',
    newPassword: '',
    confirmPassword: '',
    canSave: false,
    saving: false,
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
      .request('/api/profile')
      .then((res) => {
        this.setData({
          user: res.user,
          avatarChar: (res.user.real_name || '?').slice(0, 1),
        });
      })
      .catch((err) => wx.showToast({ title: err.message || '加载失败', icon: 'none' }));
  },

  onOld(e) { this.setData({ oldPassword: e.detail.value }); this.syncCanSave(); },
  onNew(e) { this.setData({ newPassword: e.detail.value }); this.syncCanSave(); },
  onConfirm(e) { this.setData({ confirmPassword: e.detail.value }); this.syncCanSave(); },

  syncCanSave() {
    const { oldPassword, newPassword, confirmPassword, saving } = this.data;
    this.setData({ canSave: !saving && !!oldPassword && newPassword.length >= 6 && newPassword === confirmPassword });
  },

  onSavePassword() {
    const { oldPassword, newPassword, confirmPassword, saving, canSave } = this.data;
    if (saving || !canSave) return;
    this.setData({ saving: true });
    api
      .request('/api/profile/password', {
        method: 'POST',
        data: { old_password: oldPassword, new_password: newPassword, confirm_password: confirmPassword },
      })
      .then((res) => {
        wx.showToast({ title: res.message || '已更新', icon: 'success' });
        this.setData({ oldPassword: '', newPassword: '', confirmPassword: '', saving: false, canSave: false });
      })
      .catch((err) => {
        this.setData({ saving: false });
        wx.showModal({ title: '修改失败', content: err.message || '', showCancel: false });
      });
  },

  onLogout() {
    wx.showModal({
      title: '退出登录',
      content: '确认退出当前账号？',
      confirmColor: '#d93025',
      success: (res) => {
        if (!res.confirm) return;
        api.request('/api/logout', { method: 'POST' }).catch(() => {});
        api.clearToken();
        wx.removeStorageSync('permissions');
        wx.removeStorageSync('user');
        wx.reLaunch({ url: '/pages/login/login' });
      },
    });
  },
});
