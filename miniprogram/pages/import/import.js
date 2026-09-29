const api = require('../../utils/api');

Page({
  data: {
    // 文件
    file: null,
    // 归属方式：pool 公海 / user 指定员工 / column 按文件跟进人
    ownerMode: 'pool',
    canAssign: false,
    // 员工选择
    users: [],
    userNames: [],
    userIndex: -1,
    // 提交状态
    canSubmit: false,
    uploading: false,
    progress: 0,
    // 结果报告
    report: null,
  },

  onLoad() {
    const perms = wx.getStorageSync('permissions') || {};
    this.setData({ canAssign: !!perms.assign });
    if (perms.assign) {
      this.loadUsers();
    }
  },

  syncCanSubmit() {
    const { file, uploading, ownerMode, userIndex } = this.data;
    this.setData({
      canSubmit: !uploading && !!file && (ownerMode !== 'user' || userIndex >= 0),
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
      .catch((err) => {
        wx.showToast({ title: err.message || '员工列表加载失败', icon: 'none' });
      });
  },

  // ---- 文件选择：小程序无法访问手机本地文件，需从微信聊天记录选取 ----
  onChooseFile() {
    wx.chooseMessageFile({
      count: 1,
      type: 'file',
      extension: ['csv'],
      success: (res) => {
        const raw = res.tempFiles[0];
        if (!raw) return;
        if (raw.size > 5 * 1024 * 1024) {
          wx.showToast({ title: '文件超过 5MB 上限', icon: 'none' });
          return;
        }
        this.setData({
          file: {
            path: raw.path,
            name: raw.name || '未命名.csv',
            sizeText: this.formatSize(raw.size),
          },
          report: null,
        });
        this.syncCanSubmit();
      },
    });
  },

  onRemoveFile() {
    this.setData({ file: null, report: null });
    this.syncCanSubmit();
  },

  formatSize(bytes) {
    if (bytes >= 1024 * 1024) return (bytes / 1024 / 1024).toFixed(1) + ' MB';
    if (bytes >= 1024) return (bytes / 1024).toFixed(0) + ' KB';
    return bytes + ' B';
  },

  // ---- 归属方式 ----
  onOwnerMode(e) {
    this.setData({ ownerMode: e.detail.value });
    this.syncCanSubmit();
  },

  onPickUser(e) {
    this.setData({ userIndex: Number(e.detail.value) });
    this.syncCanSubmit();
  },

  // ---- 上传导入 ----
  onImport() {
    const { file, uploading, canSubmit, ownerMode, users, userIndex } = this.data;
    if (uploading || !canSubmit) return;
    if (!file) {
      wx.showToast({ title: '请先选择 CSV 文件', icon: 'none' });
      return;
    }
    if (ownerMode === 'user' && userIndex < 0) {
      wx.showToast({ title: '请选择要分配的员工', icon: 'none' });
      return;
    }

    const formData = { owner_mode: ownerMode };
    if (ownerMode === 'user') {
      formData.assigned_to = users[userIndex].id;
    }

    this.setData({ uploading: true, canSubmit: false, progress: 0, report: null });

    api
      .uploadFile('/api/customers/import', file.path, formData, (progress) => {
        this.setData({ progress });
      })
      .then((res) => {
        this.setData({ uploading: false, progress: 100, report: res.report });
        const r = res.report;
        wx.showToast({
          title: '成功 ' + r.imported + ' 条，跳过 ' + r.skipped + ' 条，失败 ' + r.failed + ' 条',
          icon: 'none',
          duration: 2500,
        });
      })
      .catch((err) => {
        this.setData({ uploading: false, progress: 0 });
        wx.showModal({ title: '导入失败', content: err.message || '请稍后再试', showCancel: false });
      })
      .then(() => this.syncCanSubmit());
  },
});
