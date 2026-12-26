package com.deshui.crmrec;

import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;
import android.os.Build;
import android.telephony.TelephonyManager;

/**
 * 可选功能：通话挂断后发送轻量通知，点击直达客户跟进页。
 * 仅在用户于「我的」页面主动开启开关并授予电话状态权限后生效。
 */
public class CallStateReceiver extends BroadcastReceiver {
    private static final String CHANNEL = "crmrec_call";
    private static String lastState = TelephonyManager.EXTRA_STATE_IDLE;

    @Override
    public void onReceive(Context context, Intent intent) {
        if (intent == null || !TelephonyManager.ACTION_PHONE_STATE_CHANGED.equals(intent.getAction())) {
            return;
        }
        Store store = new Store(context);
        if (!store.callEndPrompt() || store.token().isEmpty()) {
            return;
        }
        String state = intent.getStringExtra(TelephonyManager.EXTRA_STATE);
        if (state == null) return;

        // 从响铃/通话中回到空闲状态，说明通话刚刚结束
        if (TelephonyManager.EXTRA_STATE_IDLE.equals(state)
                && (TelephonyManager.EXTRA_STATE_OFFHOOK.equals(lastState))) {
            notifyFollowUp(context);
        }
        lastState = state;
    }

    private void notifyFollowUp(Context ctx) {
        NotificationManager nm = (NotificationManager) ctx.getSystemService(Context.NOTIFICATION_SERVICE);
        if (nm == null) return;
        if (Build.VERSION.SDK_INT >= 26) {
            nm.createNotificationChannel(new NotificationChannel(CHANNEL, "挂断跟进提醒", NotificationManager.IMPORTANCE_HIGH));
        }
        Intent open = new Intent(ctx, MainActivity.class);
        open.putExtra(MainActivity.EXTRA_TAB, 1);
        open.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TOP);
        int flags = PendingIntent.FLAG_UPDATE_CURRENT | (Build.VERSION.SDK_INT >= 23 ? PendingIntent.FLAG_IMMUTABLE : 0);
        PendingIntent pi = PendingIntent.getActivity(ctx, 1002, open, flags);

        Notification.Builder b = Build.VERSION.SDK_INT >= 26
                ? new Notification.Builder(ctx, CHANNEL) : new Notification.Builder(ctx);
        Notification n = b.setContentTitle("通话已结束，记得写跟进")
                .setContentText("点击打开客户列表快速记录本次沟通要点")
                .setContentIntent(pi)
                .setAutoCancel(true)
                .setSmallIcon(android.R.drawable.sym_action_call)
                .build();
        nm.notify(1002, n);
    }
}
