package com.deshui.crmrec;

import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;

/** 开机后若已开启同步则自动恢复 */
public class BootReceiver extends BroadcastReceiver {
    @Override public void onReceive(Context ctx, Intent intent) {
        if (new Store(ctx).enabled()) {
            try { UploadService.start(ctx); } catch (Exception ignored) { /* 系统限制后台启动时忽略 */ }
        }
    }
}
