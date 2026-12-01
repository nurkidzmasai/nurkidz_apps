package my.nurkidz.attendance;

import android.app.Activity;
import android.app.DownloadManager;
import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.graphics.Color;
import android.graphics.Insets;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.os.Environment;
import android.webkit.CookieManager;
import android.webkit.URLUtil;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceError;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.FrameLayout;
import android.widget.Toast;
import android.view.WindowInsets;

import java.util.Objects;

// The app opens the Nurkidz website, so both always use the same database
public class MainActivity extends Activity {
    private WebView web;
    private String siteUrl;

    @Override
    protected void onCreate(Bundle state) {
        super.onCreate(state);
        siteUrl = getString(R.string.site_url);

        // ----- Screen -----
        FrameLayout root = new FrameLayout(this);
        root.setBackgroundColor(Color.parseColor("#14264A"));
        web = new WebView(this);
        root.addView(web);
        setContentView(root);

        // Keep content clear of the status bar, navigation bar and keyboard
        if (Build.VERSION.SDK_INT >= 30) {
            getWindow().setDecorFitsSystemWindows(false);
            root.setOnApplyWindowInsetsListener((view, insets) -> {
                Insets i = insets.getInsets(WindowInsets.Type.systemBars()
                        | WindowInsets.Type.displayCutout() | WindowInsets.Type.ime());
                view.setPadding(i.left, i.top, i.right, i.bottom);
                return WindowInsets.CONSUMED;
            });
        }

        // ----- Web settings -----
        WebSettings s = web.getSettings();
        s.setJavaScriptEnabled(true);
        s.setDomStorageEnabled(true);
        s.setAllowFileAccess(false);
        s.setAllowContentAccess(false);
        web.setWebChromeClient(new WebChromeClient());   // needed for "Are you sure?" pop-ups

        web.setWebViewClient(new WebViewClient() {
            // Our website stays in the app; other links (Google Maps) open outside
            @Override
            public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest request) {
                Uri url = request.getUrl();
                if (!request.isForMainFrame() || isOurSite(url)) return false;
                try {
                    startActivity(new Intent(Intent.ACTION_VIEW, url));
                } catch (ActivityNotFoundException e) {
                    Toast.makeText(MainActivity.this, "No app can open this link", Toast.LENGTH_LONG).show();
                }
                return true;
            }

            // No internet: show a simple message with a retry link
            @Override
            public void onReceivedError(WebView view, WebResourceRequest request, WebResourceError error) {
                if (!request.isForMainFrame()) return;
                String page = "<meta name='viewport' content='width=device-width'>"
                        + "<body style='font-family:sans-serif;text-align:center;padding:60px 20px'>"
                        + "<h2>Cannot connect</h2><p>Check your internet connection.</p>"
                        + "<p><a href='" + siteUrl + "'>Try again</a></p></body>";
                view.loadDataWithBaseURL(null, page, "text/html", "utf-8", null);
            }
        });

        // ----- CSV export and backup go to the phone's Downloads folder -----
        web.setDownloadListener((url, agent, disposition, mime, length) -> {
            Uri link = Uri.parse(url);
            if (!isOurSite(link)) return;
            String name = URLUtil.guessFileName(url, disposition, mime);
            DownloadManager.Request r = new DownloadManager.Request(link);
            String cookie = CookieManager.getInstance().getCookie(url);   // proves who is logged in
            if (cookie != null) r.addRequestHeader("Cookie", cookie);
            r.addRequestHeader("User-Agent", agent);
            r.setDestinationInExternalPublicDir(Environment.DIRECTORY_DOWNLOADS, name);
            r.setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED);
            ((DownloadManager) getSystemService(DOWNLOAD_SERVICE)).enqueue(r);
            Toast.makeText(this, "Downloading " + name, Toast.LENGTH_SHORT).show();
        });

        if (state == null || web.restoreState(state) == null) web.loadUrl(siteUrl);
    }

    private boolean isOurSite(Uri url) {
        Uri home = Uri.parse(siteUrl);
        return Objects.equals(home.getScheme(), url.getScheme()) && Objects.equals(home.getAuthority(), url.getAuthority());
    }

    // Back button goes to the previous page first
    @Override
    public void onBackPressed() {
        if (web.canGoBack()) web.goBack(); else super.onBackPressed();
    }

    @Override
    protected void onSaveInstanceState(Bundle out) {
        super.onSaveInstanceState(out);
        web.saveState(out);
    }

    @Override
    protected void onPause() {
        super.onPause();
        CookieManager.getInstance().flush();   // remember the login
    }
}
