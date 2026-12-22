/**
 * Mucronix Reviews
 * (C) 2026 Mucronix
 * License GNU General Public License version 2 or later; see LICENSE.txt
 */
(() => {
  'use strict';

  const asJson = (address) => {
    const url = new URL(address, window.location.href);

    url.searchParams.set('format', 'json');

    return url;
  };

  // A button that does nothing without this script is hidden until here. A form with "Cancel" (a layout of the
  // template made before 1.3.0 has none) hides, while open, the button that opened it
  const reveal = (root) => {
    root.querySelectorAll('.mxr-more[hidden], .mxr-cancel[hidden]').forEach((button) => {
      button.hidden = false;

      const form = button.closest('.mxr-form');

      if (button.classList.contains('mxr-cancel') && form) {
        form.classList.add('mxr-form--js');
      }
    });
  };

  // The stars chosen, else the first: where the keyboard goes on when the button that opened the form is hidden
  const firstField = (form) => form.querySelector('input[name="rating"]:checked, input[name="rating"], textarea');

  // "Cancel": the form closed, what was entered kept until the page is loaded again, an error message gone, the
  // keyboard on the button that opens the form again
  const cancel = (block, button) => {
    const form = button.closest('.mxr-form');
    const status = block.querySelector('.mxr-status');

    if (!form) {
      return;
    }

    form.open = false;

    if (status && status.classList.contains('mxr-status--error')) {
      const failure = (block.dataset.mxrFailure || '').split(' ').filter(Boolean);

      status.textContent = '';
      status.classList.remove(...failure, 'mxr-status--error');
    }

    const summary = form.querySelector(':scope > summary');

    if (summary) {
      summary.focus();
    }
  };

  const tell = (block, message, isError) => {
    const status = block.querySelector('.mxr-status');

    // The classes of the template for a message, those of UIkit for example
    const success = (block.dataset.mxrSuccess || '').split(' ').filter(Boolean);
    const failure = (block.dataset.mxrFailure || '').split(' ').filter(Boolean);

    status.textContent = message;
    status.classList.remove(...success, ...failure);
    status.classList.add(...(isError ? failure : success));
    status.classList.toggle('mxr-status--error', isError);
    status.classList.toggle('mxr-status--success', !isError);
    status.scrollIntoView({ block: 'nearest' });
  };

  const read = async (response) => {
    try {
      return await response.json();
    } catch (e) {
      return null;
    }
  };

  const send = async (block, form) => {
    const button = form.querySelector('[type="submit"]');

    button.disabled = true;

    try {
      const response = await fetch(asJson(form.action), {
        method: 'POST',
        body: new FormData(form),
        credentials: 'same-origin',
      });
      const answer = await read(response);

      if (answer && answer.success) {
        const body = block.querySelector('.mxr-body');

        body.innerHTML = answer.html;
        reveal(body);
        tell(block, answer.message, false);

        // What had the focus is gone with the old form
        block.querySelector('.mxr-status').focus({ preventScroll: true });

        return;
      }

      tell(block, (answer && answer.message) || block.dataset.mxrError, true);
    } catch (e) {
      tell(block, block.dataset.mxrError, true);
    }

    button.disabled = false;
  };

  const more = async (block, button) => {
    button.disabled = true;

    try {
      const url = asJson(button.dataset.mxrUrl);

      url.searchParams.set('offset', button.dataset.mxrOffset);

      const response = await fetch(url, { credentials: 'same-origin' });
      const answer = await read(response);

      if (answer && answer.success) {
        const list = block.querySelector('.mxr-list');
        const known = list.children.length;

        list.insertAdjacentHTML('beforeend', answer.html);

        // The keyboard goes on with the first of the new reviews
        if (list.children[known]) {
          list.children[known].tabIndex = -1;
          list.children[known].focus({ preventScroll: true });
        }

        if (answer.next === null) {
          button.remove();
        } else {
          button.dataset.mxrOffset = answer.next;
          button.disabled = false;
        }

        return;
      }

      tell(block, (answer && answer.message) || block.dataset.mxrError, true);
    } catch (e) {
      tell(block, block.dataset.mxrError, true);
    }

    button.disabled = false;
  };

  document.addEventListener('submit', (event) => {
    const block = event.target.closest('.mxr-block');

    if (block && event.target.matches('[data-mxr-form]')) {
      event.preventDefault();
      send(block, event.target);
    }
  });

  // Enter on a star does not send the form, as the browser does for a radio button: the keyboard comes to the stars when
  // the form opens, and an Enter held or pressed twice on the button that opened it would send it. The arrows and Space
  // choose the stars as before; "Send" and "Save" send
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Enter' && event.target.matches('[data-mxr-form] input[type="radio"]')) {
      event.preventDefault();
    }
  });

  document.addEventListener('click', (event) => {
    const button = event.target.closest('.mxr-more, .mxr-cancel');
    const block = button && button.closest('.mxr-block');

    if (block && button.classList.contains('mxr-cancel')) {
      cancel(block, button);

      return;
    }

    if (block) {
      more(block, button);

      return;
    }

    // The button that opened the form is hidden once it is open: the keyboard goes on with the stars
    const summary = event.target.closest('.mxr-form--js > summary');
    const form = summary && summary.parentElement;

    if (form && !form.open) {
      form.addEventListener('toggle', () => {
        const field = form.open && firstField(form);

        if (field) {
          field.focus();
        }
      }, { once: true });
    }
  });

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => reveal(document));
  } else {
    reveal(document);
  }
})();
