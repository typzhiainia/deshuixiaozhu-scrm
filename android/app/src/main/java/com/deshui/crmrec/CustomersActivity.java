package com.deshui.crmrec;

import android.app.Activity;
import android.content.Intent;
import android.os.Bundle;

/** 兼容入口：统一跳转到主界面「客户」Tab */
public class CustomersActivity extends Activity {
    @Override
    protected void onCreate(Bundle b) {
        super.onCreate(b);
        Intent i = new Intent(this, MainActivity.class);
        i.putExtra(MainActivity.EXTRA_TAB, 1);
        i.addFlags(Intent.FLAG_ACTIVITY_CLEAR_TOP | Intent.FLAG_ACTIVITY_SINGLE_TOP);
        startActivity(i);
        finish();
    }
}
