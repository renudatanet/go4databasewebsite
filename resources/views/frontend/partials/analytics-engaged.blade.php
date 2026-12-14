{{-- Google Analytics counts a visit as engaged (not a bounce) after 10 seconds,
     but only hears of it with the next message it gets, which for someone who
     reads one page is the one sent while leaving. Phones often lose that one,
     and a real reader was then a bounce. So one message goes out as soon as the
     page has been in front of the visitor for 10 seconds; shorter visits send
     nothing and stay bounces. Counted from when gtag.js runs, as Google's own
     clock does, plus three: Google's starts up to a second or so later, and at
     11 one message in eight left at 9.9s and did not count. It goes straight
     to dataLayer, so Admin > Tracking does not record it as a site event.
     Do not mark "engaged_10s" as a key event in Google Analytics. --}}
<script>
(function () {
  var seconds = 0;
  var timer = setInterval(function () {
    if (!window.google_tag_manager || document.visibilityState !== 'visible' || !document.hasFocus()) { return; }
    if (++seconds < 13) { return; }
    clearInterval(timer);
    (function () { (window.dataLayer = window.dataLayer || []).push(arguments); })('event', 'engaged_10s', {});
  }, 1000);
})();
</script>
