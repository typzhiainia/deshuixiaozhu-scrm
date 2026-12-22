// 请求封装：统一携带 X-Api-Token，统一处理 401
const { BASE_URL } = require('../config');

const TOKEN_KEY = 'api_token';

function getToken() {
  return wx.getStorageSync(TOKEN_KEY) || '';
}

function setToken(token) {
  wx.setStorageSync(TOKEN_KEY, token);
}

function clearToken() {
  wx.removeStorageSync(TOKEN_KEY);
}

function authHeaders() {
  return {
    'X-Api-Token': getToken(),
    Accept: 'application/json',
  };
}

// 处理 401：清 token 回登录页
function handleUnauthorized() {
  clearToken();
  wx.reLaunch({ url: '/pages/login/login' });
}

function request(path, options) {
  const opts = options || {};
  return new Promise((resolve, reject) => {
    wx.request({
      url: BASE_URL + path,
      method: opts.method || 'GET',
      data: opts.data || {},
      header: Object.assign(authHeaders(), opts.header || {}),
      success(res) {
        if (res.statusCode === 401) {
          handleUnauthorized();
          reject({ ok: false, message: '登录已过期，请重新登录' });
          return;
        }
        const body = res.data || {};
        if (res.statusCode >= 200 && res.statusCode < 300 && body.ok) {
          resolve(body);
        } else {
          reject({ ok: false, message: body.message || ('请求失败（' + res.statusCode + '）') });
        }
      },
      fail(err) {
        reject({ ok: false, message: '网络异常，请检查服务端地址与网络', detail: err });
      },
    });
  });
}

// 文件上传（multipart/form-data），用于批量导入
// onProgress: 可选回调，参数为 0-100 的进度百分比
function uploadFile(path, filePath, formData, onProgress) {
  return new Promise((resolve, reject) => {
    const task = wx.uploadFile({
      url: BASE_URL + path,
      filePath,
      name: 'file',
      formData: formData || {},
      header: authHeaders(),
      success(res) {
        if (res.statusCode === 401) {
          handleUnauthorized();
          reject({ ok: false, message: '登录已过期，请重新登录' });
          return;
        }
        let body;
        try {
          body = JSON.parse(res.data);
        } catch (e) {
          reject({ ok: false, message: '服务端返回异常，请确认 BASE_URL 指向正确的接口地址' });
          return;
        }
        if (res.statusCode >= 200 && res.statusCode < 300 && body.ok) {
          resolve(body);
        } else {
          reject({ ok: false, message: body.message || '导入失败' });
        }
      },
      fail(err) {
        reject({ ok: false, message: '上传失败，请检查网络', detail: err });
      },
    });
    if (typeof onProgress === 'function' && task && task.onProgressUpdate) {
      task.onProgressUpdate((res) => onProgress(res.progress));
    }
  });
}

module.exports = {
  BASE_URL,
  getToken,
  setToken,
  clearToken,
  request,
  uploadFile,
};
