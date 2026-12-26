// The user's time zone, so "due today" means their today (localToday() in includes/bootstrap.php)
try {
  document.cookie = 'timeZone=' + encodeURIComponent(Intl.DateTimeFormat().resolvedOptions().timeZone) + ';path=/;max-age=31536000;SameSite=Lax';
} catch (e) { /* the server's day will do */ }

// PHP reads only the first 1,000 or so fields of a form and drops the rest without a word.
// A longer form is sent as one field instead, which includes/bootstrap.php unpacks.
(function () {
  let sent = false;
  // On window, so the page's own checks have already had their say
  window.addEventListener('submit', function (e) {
    const form = e.target;
    if (e.defaultPrevented || form.method !== 'post' || form.enctype === 'multipart/form-data') return;
    const fields = [...new FormData(form)];
    const button = e.submitter;
    if (button && button.name) fields.push([button.name, button.value]);
    if (fields.length < 800) return;
    e.preventDefault();
    if (sent) return;
    sent = true;
    const one = document.createElement('form');
    const packed = document.createElement('input');
    one.method = 'post';
    one.action = button && button.hasAttribute('formaction') ? button.formAction : form.getAttribute('action') || location.href;
    one.hidden = true;
    packed.type = 'hidden';
    packed.name = 'packed';
    packed.value = JSON.stringify(fields);
    one.append(packed);
    document.body.append(one);
    one.submit();
  });
  window.addEventListener('pageshow', function () { sent = false; });
})();
