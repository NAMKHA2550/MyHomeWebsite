
(() => {
  const q = id => document.getElementById(id);

  const trigger = q('searchDateTrigger');
  const popup = q('stayCalendar');
  const days = q('stayDays');
  const inField = q('searchIn');
  const outField = q('searchOut');

  if (!trigger || !popup || !days || !inField || !outField) return;

  const today = new Date();
  today.setHours(0, 0, 0, 0);

  const parse = s => s ? new Date(s + 'T12:00:00') : null;
  const iso = d => [
    d.getFullYear(),
    String(d.getMonth() + 1).padStart(2, '0'),
    String(d.getDate()).padStart(2, '0')
  ].join('-');

  const fmt = d => d.toLocaleDateString('en-MY', {
    day: 'numeric',
    month: 'short',
    year: 'numeric'
  });

  let start = parse(inField.value);
  let end = parse(outField.value);
  let month = new Date(
    (start || today).getFullYear(),
    (start || today).getMonth(),
    1
  );

  // Keep original values until Apply is clicked
  let savedStart = start;
  let savedEnd = end;

  function label() {
    trigger.textContent = savedStart && savedEnd
      ? fmt(savedStart) + ' – ' + fmt(savedEnd) + ' ▾'
      : 'Choose check-in – check-out ▾';
  }

  function openCalendar() {
    start = savedStart;
    end = savedEnd;
    popup.hidden = false;
    trigger.setAttribute('aria-expanded', 'true');
    render();
  }

  function closeCalendar() {
    popup.hidden = true;
    trigger.setAttribute('aria-expanded', 'false');
  }

  function render() {
    q('stayDateStatus').textContent = start && end
      ? fmt(start) + ' – ' + fmt(end)
      : start ? fmt(start) + ' · Now select check-out' : 'Select check-in, then check-out';

    q('stayMonth').textContent = month.toLocaleDateString('en-MY', {
      month: 'long',
      year: 'numeric'
    });

    days.replaceChildren();

    for (let i = 0; i < month.getDay(); i++) {
      days.append(document.createElement('span'));
    }

    const totalDays = new Date(
      month.getFullYear(),
      month.getMonth() + 1,
      0
    ).getDate();

    for (let i = 1; i <= totalDays; i++) {
      const d = new Date(
        month.getFullYear(),
        month.getMonth(),
        i,
        12
      );

      const b = document.createElement('button');
      b.type = 'button';
      b.textContent = i;
      b.disabled = d < today;

      b.className =
        ((start && iso(d) === iso(start)) ||
        (end && iso(d) === iso(end)) ? 'selected ' : '') +
        (start && end && d > start && d < end ? 'between' : '');

      b.onclick = event => {
        event.preventDefault();
        event.stopPropagation();

        if (!start || end || d <= start) {
          start = d;
          end = null;
        } else {
          end = d;
        }

        // Calendar stays open after selecting dates
        render();
      };

      days.append(b);
    }
  }

  trigger.onclick = event => {
    event.preventDefault();
    event.stopPropagation();

    if (popup.hidden) {
      openCalendar();
    } else {
      closeCalendar();
    }
  };

  q('stayPrev').onclick = event => {
    event.preventDefault();
    event.stopPropagation();
    month = new Date(month.getFullYear(), month.getMonth() - 1, 1);
    render();
  };

  q('stayNext').onclick = event => {
    event.preventDefault();
    event.stopPropagation();
    month = new Date(month.getFullYear(), month.getMonth() + 1, 1);
    render();
  };

  q('stayCancel').onclick = event => {
    event.preventDefault();
    event.stopPropagation();

    start = savedStart;
    end = savedEnd;
    closeCalendar();
    trigger.focus();
  };

  q('stayApply').onclick = event => {
    event.preventDefault();
    event.stopPropagation();

    if (!start || !end) {
      q('stayDateStatus').textContent =
        'Please select both check-in and check-out dates';
      return;
    }

    savedStart = start;
    savedEnd = end;

    inField.value = iso(savedStart);
    outField.value = iso(savedEnd);

    inField.dispatchEvent(new Event('change', { bubbles: true }));
    outField.dispatchEvent(new Event('change', { bubbles: true }));

    label();
    closeCalendar();
    trigger.focus();
  };

  document.addEventListener('click', event => {
    if (!popup.contains(event.target) && !trigger.contains(event.target)) closeCalendar();
  });

  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && !popup.hidden) {
      closeCalendar();
      trigger.focus();
    }
  });

  label();
  render();
})();
