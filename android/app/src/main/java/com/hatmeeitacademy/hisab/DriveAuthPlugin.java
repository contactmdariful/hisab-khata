package com.hatmeeitacademy.hisab;

import android.accounts.Account;
import com.getcapacitor.JSObject;
import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;
import com.google.android.gms.auth.api.identity.AuthorizationRequest;
import com.google.android.gms.auth.api.identity.Identity;
import com.google.android.gms.common.api.Scope;
import java.util.Collections;

// আগে দেওয়া Drive অনুমতি থেকে কোনো স্ক্রিন ছাড়াই নতুন টোকেন আনে, যাতে ব্যাকআপ না থামে
@CapacitorPlugin(name = "DriveAuth")
public class DriveAuthPlugin extends Plugin {

    @PluginMethod
    public void token(PluginCall call) {
        AuthorizationRequest.Builder request = AuthorizationRequest.builder()
            .setRequestedScopes(Collections.singletonList(new Scope("https://www.googleapis.com/auth/drive.appdata")));
        String email = call.getString("email");
        if (email != null && !email.isEmpty()) request.setAccount(new Account(email, "com.google"));

        Identity.getAuthorizationClient(getActivity())
            .authorize(request.build())
            .addOnSuccessListener(result -> {
                if (result.hasResolution() || result.getAccessToken() == null) {
                    call.reject("sign in needed");
                    return;
                }
                JSObject out = new JSObject();
                out.put("accessToken", result.getAccessToken());
                call.resolve(out);
            })
            .addOnFailureListener(e -> call.reject(String.valueOf(e.getMessage())));
    }
}
