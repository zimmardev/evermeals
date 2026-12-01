'use strict';

(() => {
  const timerKey = 'evermealsTimersV1';
  const dock = document.getElementById('timer-dock');
  const status = document.getElementById('timer-status');
  const announce = (message) => {
    if (!status) return;
    status.textContent = message;
    status.hidden = false;
  };
  const readTimers = () => {
    try {
      const parsed = JSON.parse(localStorage.getItem(timerKey) || '{}');
      if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) return {};
      return Object.fromEntries(Object.entries(parsed).filter(([, timer]) =>
        timer && typeof timer === 'object'
        && typeof timer.recipeTitle === 'string'
        && typeof timer.step === 'string'
        && Number.isFinite(timer.startedAt)
        && Number.isFinite(timer.endsAt)
      ));
    } catch (error) {
      announce('Timer konnten nicht aus dem Browserspeicher geladen werden.');
      return {};
    }
  };
  const saveTimers = (timers) => {
    try {
      localStorage.setItem(timerKey, JSON.stringify(timers));
      return true;
    } catch (error) {
      announce('Timer konnten nicht im Browserspeicher gespeichert werden.');
      return false;
    }
  };
  const timers = readTimers();
  const formatRemaining = (seconds) => {
    const minutes = Math.floor(seconds / 60);
    const remainder = seconds % 60;
    return `${String(minutes).padStart(2, '0')}:${String(remainder).padStart(2, '0')}`;
  };
  const render = () => {
    if (!dock) return;
    dock.replaceChildren();
    const entries = Object.entries(timers).sort((a, b) => a[1].startedAt - b[1].startedAt);
    if (entries.length === 0) {
      dock.hidden = true;
      return;
    }
    dock.hidden = false;
    const heading = document.createElement('h2');
    heading.textContent = `Laufende Timer (${entries.length})`;
    dock.append(heading);
    const now = Date.now();
    for (const [key, timer] of entries) {
      const remaining = Math.max(0, Math.ceil((timer.endsAt - now) / 1000));
      const row = document.createElement('div');
      row.className = 'timer-entry';
      const label = document.createElement('span');
      label.textContent = `${timer.recipeTitle} · Schritt ${timer.step}`;
      const time = document.createElement('strong');
      time.textContent = remaining === 0 ? 'Fertig!' : formatRemaining(remaining);
      if (remaining === 0) time.className = 'timer-complete';
      const stop = document.createElement('button');
      stop.type = 'button';
      stop.className = 'secondary stop-timer';
      stop.textContent = 'Entfernen';
      stop.setAttribute('aria-label', `Timer für ${timer.recipeTitle}, Schritt ${timer.step} entfernen`);
      stop.addEventListener('click', () => {
        delete timers[key];
        saveTimers(timers);
        render();
      });
      row.append(label, time, stop);
      dock.append(row);
    }
  };

  document.addEventListener('click', (event) => {
    const showMoreButton = event.target.closest('[data-show-more-suggestions]');
    if (showMoreButton) {
      const list = document.getElementById(showMoreButton.dataset.showMoreSuggestions);
      if (!list) {
        announce('Weitere Vorschläge konnten nicht angezeigt werden.');
        return;
      }
      list.querySelectorAll('li[hidden]').forEach((item, index) => {
        if (index < 10) item.hidden = false;
      });
      showMoreButton.remove();
      return;
    }

    const startButton = event.target.closest('.start-timer');
    if (startButton) {
      const recipeId = startButton.dataset.recipeId;
      const step = startButton.dataset.step;
      const key = `${recipeId}:${step}`;
      const now = Date.now();
      timers[key] = {
        recipeTitle: startButton.dataset.recipeTitle || 'Rezept',
        step,
        startedAt: now,
        endsAt: now + Number(startButton.dataset.timerSeconds) * 1000,
      };
      saveTimers(timers);
      announce(`Timer für Schritt ${step} gestartet.`);
      render();
      return;
    }

    const addButton = event.target.closest('[data-add-row]');
    if (addButton) {
      const kind = addButton.dataset.addRow;
      const list = document.getElementById(kind);
      if (!list || list.children.length >= 40) {
        announce('Es sind höchstens 40 Einträge pro Rezept möglich.');
        return;
      }
      const row = document.createElement('div');
      if (kind === 'ingredients') {
        row.className = 'repeat-row ingredient-row';
        row.innerHTML = '<label>Zutat<input name="ingredient_name[]" maxlength="180"></label>'
          + '<label>Menge<input name="ingredient_quantity[]" type="text" inputmode="decimal" maxlength="14" placeholder="z. B. 1,5"></label>'
          + '<label>Einheit<input name="ingredient_unit[]" maxlength="60"></label>'
          + '<button type="button" class="remove-row secondary" aria-label="Zutat entfernen">Entfernen</button>';
      } else {
        row.className = 'repeat-row step-row';
        row.innerHTML = '<label>Schritt<textarea name="step_instruction[]" rows="3" maxlength="4000"></textarea></label>'
          + '<label>Timer (Minuten, optional)<input name="step_timer_minutes[]" type="number" min="0.1" max="1440" step="0.1"></label>'
          + '<button type="button" class="remove-row secondary" aria-label="Schritt entfernen">Entfernen</button>';
      }
      list.append(row);
      return;
    }

    const removeButton = event.target.closest('.remove-row');
    if (removeButton) {
      const row = removeButton.closest('.repeat-row');
      const list = row && row.parentElement;
      if (row && list && list.children.length > 1) row.remove();
      else if (row) row.querySelectorAll('input, textarea').forEach((input) => { input.value = ''; });
    }
  });

  document.addEventListener('submit', (event) => {
    const message = event.target instanceof HTMLFormElement ? event.target.dataset.confirm : '';
    if (message && !window.confirm(message)) {
      event.preventDefault();
    }
  });

  render();
  window.setInterval(render, 1000);
})();

if ('serviceWorker' in navigator && window.isSecureContext) {
  window.addEventListener('load', () => {
    navigator.serviceWorker.register('sw.js')
      .catch((error) => console.error('Evermeals service worker registration failed:', error));
  });
}
