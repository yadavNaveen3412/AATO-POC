<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $package->title }}</title>
<style>
  html, body { margin:0; padding:0; height:100%; background:#0f172a; overflow:hidden; }
  #frame { position:fixed; inset:0; width:100%; height:100%; border:0; }
  #bar { position:fixed; top:0; left:0; right:0; height:0; }
</style>
</head>
<body>
<script>
/*
 * The SCORM runtime.
 *
 * SCORM's API is SYNCHRONOUS — content calls LMSGetValue and expects a string
 * back on the next line. That single fact dictates everything here: the data
 * model is preloaded into this page before the content frame is created, reads
 * are answered from memory, and writes are queued and flushed over HTTP after
 * the fact. There is no way to put a network round trip inside these functions
 * without breaking the contract the content was built against.
 *
 * The cost is that a write is durable slightly after it is made. Commit and
 * Terminate flush explicitly, and the page also flushes on unload with
 * sendBeacon, which survives the tab closing where fetch does not.
 */
(function () {
  "use strict";

  var ENDPOINT = @json($endpoint);
  var AUTH     = @json($auth);
  var VERSION  = @json($version);

  var model   = @json((object) $values);
  var pending = {};
  var lastError = "0";
  var initialised = false;
  var finished = false;

  function post(path, body, beacon) {
    var url = ENDPOINT + path;

    // On unload only sendBeacon is guaranteed to leave the page. It cannot
    // carry an Authorization header, so the credential travels in the body —
    // acceptable because it is a single-attempt token and this is the last
    // thing the page ever does.
    if (beacon && navigator.sendBeacon) {
      var payload = new Blob([JSON.stringify(Object.assign({ auth: AUTH }, body))],
                             { type: "application/json" });
      return navigator.sendBeacon(url, payload);
    }

    return fetch(url, {
      method: "POST",
      headers: { "Content-Type": "application/json", "Authorization": "Bearer " + AUTH },
      body: JSON.stringify(body),
      keepalive: true,
    }).catch(function () { /* the learner's course must not fail on our network */ });
  }

  function flush(kind, beacon) {
    var values = pending;
    pending = {};
    return post("/" + kind, { values: values }, beacon);
  }

  /* ------------------------------------------------------------- data model */

  function get(element) {
    lastError = "0";

    if (!initialised) { lastError = "301"; return ""; }

    // Children counts are answered from what the content has actually written,
    // because a course that asks for _count before writing anything expects 0
    // rather than an error.
    var m = /^(cmi\.(?:interactions|objectives))\._count$/.exec(element);
    if (m) {
      var n = -1, re = new RegExp("^" + m[1].replace(".", "\\.") + "\\.(\\d+)\\.");
      Object.keys(model).forEach(function (k) {
        var hit = re.exec(k);
        if (hit) n = Math.max(n, parseInt(hit[1], 10));
      });
      return String(n + 1);
    }

    if (element === "cmi.core._children" || element === "cmi._version") return "";

    return Object.prototype.hasOwnProperty.call(model, element) ? String(model[element]) : "";
  }

  function set(element, value) {
    lastError = "0";

    if (!initialised) { lastError = "301"; return "false"; }
    if (finished)     { lastError = "301"; return "false"; }

    model[element] = String(value);
    pending[element] = String(value);

    return "true";
  }

  function initialize() {
    if (initialised) { lastError = "101"; return "false"; }
    initialised = true;
    lastError = "0";
    post("/initialize", {});
    return "true";
  }

  function commit() {
    if (!initialised) { lastError = "301"; return "false"; }
    lastError = "0";
    flush("commit");
    return "true";
  }

  function finish() {
    if (!initialised || finished) { lastError = "301"; return "false"; }
    finished = true;
    lastError = "0";
    flush("terminate", true);
    return "true";
  }

  function error()   { return lastError; }
  function errorStr(){ return lastError === "0" ? "No error" : "Error " + lastError; }
  function diag()    { return ""; }

  /* ------------------------------------------------------- the API objects */

  /*
   * Which object to expose is decided by the manifest, not offered as both.
   * A 1.2 course that finds API_1484_11 does not recognise it and reports
   * nothing; a 2004 course that finds API behaves the same way. Exposing both
   * would let content bind to the wrong one and fail silently.
   */
  if (VERSION === "2004") {
    window.API_1484_11 = {
      Initialize: initialize,
      Terminate: finish,
      GetValue: get,
      SetValue: set,
      Commit: commit,
      GetLastError: error,
      GetErrorString: errorStr,
      GetDiagnostic: diag,
    };
  } else {
    window.API = {
      LMSInitialize: initialize,
      LMSFinish: finish,
      LMSGetValue: get,
      LMSSetValue: set,
      LMSCommit: commit,
      LMSGetLastError: error,
      LMSGetErrorString: errorStr,
      LMSGetDiagnostic: diag,
    };
  }

  // Periodic flush, so a course that never calls Commit — and there are many —
  // still leaves a record of a learner who worked for twenty minutes.
  setInterval(function () {
    if (initialised && !finished && Object.keys(pending).length) flush("commit");
  }, 15000);

  window.addEventListener("pagehide", function () {
    if (!initialised || finished) return;
    finished = true;
    flush("terminate", true);
  });
})();
</script>

{{--
  The content frame is created only after the API exists on this window.
  A SCORM course looks for the API as it loads, and a frame written into the
  markup above this script would be racing it.
--}}
<script>
  document.write('<iframe id="frame" title="' + @json($package->title).replace(/"/g, "&quot;") +
                 '" src="' + @json($contentUrl) + '" allowfullscreen></iframe>');
</script>
<noscript>This course needs JavaScript.</noscript>
</body>
</html>
