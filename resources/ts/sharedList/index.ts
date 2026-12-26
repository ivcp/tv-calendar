import {
  addSharedListShow,
  addShow,
  deleteSharedList,
  get,
  importSharedList,
  removeSharedListShow,
  reorderSharedList,
} from '../utils/ajax';
import { confirmDialog } from '../utils/confirmDialog';
import {
  getLocalShowlist,
  setLocalShowList,
} from '../utils/localStorageHelpers';
import { notification } from '../utils/notification';

const debounce = <T extends unknown[]>(
  fn: (...args: T) => void,
  delay = 300,
) => {
  let timeoutId: ReturnType<typeof setTimeout>;
  return (...args: T) => {
    clearTimeout(timeoutId);
    timeoutId = setTimeout(() => fn(...args), delay);
  };
};

type ListShow = {
  id: number;
  name: string;
  slug?: string;
  imageMedium?: string | null;
};

type ReorderHandle = {
  hasShow: (showId: string | number) => boolean;
  appendItem: (show: ListShow) => HTMLLIElement | null;
};

document.addEventListener('DOMContentLoaded', () => {
  setupCopyButtons();
  setupDeleteButtons();
  setupShowPicker(setupReorder());
  setupSelectAll();
  setupCreateForm();
  setupViewerActions();
  setupDescriptionLimit();
});

const DESCRIPTION_MAX_LENGTH = 500;

const setupDescriptionLimit = () => {
  const textareas = document.querySelectorAll<HTMLTextAreaElement>(
    'textarea[name="description"]',
  );
  textareas.forEach(textarea => {
    const validate = () => {
      const length = Array.from(textarea.value).length;
      const tooLong = length > DESCRIPTION_MAX_LENGTH;
      textarea.setCustomValidity(
        tooLong
          ? `Description must be ${DESCRIPTION_MAX_LENGTH} characters or less.`
          : '',
      );
      textarea.classList.toggle('textarea-error', tooLong);
    };

    textarea.addEventListener('input', validate);
    validate();
  });
};

const setupCopyButtons = () => {
  const buttons = document.querySelectorAll<HTMLButtonElement>('[data-copy-url]');
  buttons.forEach(button => {
    button.addEventListener('click', async () => {
      const url = button.dataset.copyUrl;
      if (!url) {
        return;
      }
      try {
        await navigator.clipboard.writeText(url);
        notification(['Link copied'], 'alert-success');
      } catch {
        notification(['Could not copy the link'], 'alert-error');
      }
    });
  });
};

const setupDeleteButtons = () => {
  const buttons = document.querySelectorAll<HTMLButtonElement>('[data-delete-list]');
  buttons.forEach(button => {
    button.addEventListener('click', async () => {
      const listId = button.dataset.deleteList;
      if (!listId) {
        return;
      }
      const title = button.dataset.listTitle?.trim() || 'this list';
      const confirmed = await confirmDialog({
        title: `Delete "${title}"?`,
        message:
          'The share link will stop working immediately. This cannot be undone.',
        confirmLabel: 'Delete list',
        danger: true,
      });
      if (!confirmed) {
        return;
      }

      button.disabled = true;
      const result = await deleteSharedList(listId);
      if (result.error) {
        button.disabled = false;
        notification(result.messages, 'alert-error');
        return;
      }
      window.location.href = '/lists';
    });
  });
};

const setupCreateForm = () => {
  const form = document.getElementById('create-shared-list-form');
  if (!(form instanceof HTMLFormElement)) {
    return;
  }
  form.addEventListener('submit', event => {
    const checked = form.querySelectorAll<HTMLInputElement>(
      'input[name="shows[]"]:checked',
    );
    if (checked.length === 0) {
      event.preventDefault();
      notification(['Add at least one show'], 'alert-error');
    }
  });
};

const setupSelectAll = () => {
  const toggle = document.getElementById('toggle-all-shows');
  const container = document.getElementById('selected-shows');
  if (!(toggle instanceof HTMLInputElement) || !(container instanceof HTMLElement)) {
    return;
  }

  const checkboxes = () =>
    Array.from(
      container.querySelectorAll<HTMLInputElement>(
        'input[name="shows[]"]',
      ),
    );

  const sync = () => {
    const boxes = checkboxes();
    const checkedCount = boxes.filter(box => box.checked).length;
    toggle.disabled = boxes.length === 0;
    toggle.checked = boxes.length > 0 && checkedCount === boxes.length;
    toggle.indeterminate = checkedCount > 0 && checkedCount < boxes.length;
  };

  toggle.addEventListener('change', () => {
    checkboxes().forEach(box => {
      box.checked = toggle.checked;
    });
    sync();
  });

  container.addEventListener('change', sync);
  new MutationObserver(sync).observe(container, { childList: true });
  sync();
};

const createSearchMessage = (message: string): HTMLLIElement => {
  const item = document.createElement('li');
  item.className = 'rounded-lg p-2 text-sm text-base-content/70';
  item.textContent = message;
  return item;
};

const setupViewerActions = () => {
  const buttons =
    document.querySelectorAll<HTMLButtonElement>('.add-shared-show');
  const importButton = document.getElementById('import-shared-list');
  if (
    buttons.length === 0 &&
    !(importButton instanceof HTMLButtonElement)
  ) {
    return;
  }

  const user = document.body.dataset.authenticated === 'true';

  const markAdded = (button: HTMLButtonElement) => {
    button.disabled = true;
    button.textContent = 'On your list';
    button.classList.remove('btn-primary');
    button.classList.add('btn-outline');
  };

  if (!user) {
    const localShowlist = getLocalShowlist();
    buttons.forEach(button => {
      const showId = button.dataset.showId;
      if (showId && localShowlist.includes(showId)) {
        markAdded(button);
      }
    });
  }

  buttons.forEach(button => {
    button.addEventListener('click', async () => {
      if (button.disabled) {
        return;
      }
      const showId = button.dataset.showId;
      if (!showId) {
        return;
      }
      const name = button.dataset.showName?.trim() || 'show';
      button.disabled = true;

      if (user) {
        const result = await addShow(showId);
        if (result.error) {
          button.disabled = false;
          notification(result.messages, 'alert-error');
          return;
        }
        notification(result.messages, 'alert-success');
        markAdded(button);
        return;
      }

      const localShowlist = getLocalShowlist();
      if (localShowlist.length >= 10) {
        button.disabled = false;
        notification(
          ['Maximum of 10 shows reached. Create an account to add more'],
          'alert-error',
        );
        return;
      }
      setLocalShowList([showId, ...localShowlist]);
      markAdded(button);
      notification([`${name} added`], 'alert-success');
    });
  });

  if (importButton instanceof HTMLButtonElement) {
    importButton.addEventListener('click', async () => {
      const token = importButton.dataset.listToken;
      if (!token || importButton.disabled) {
        return;
      }
      importButton.disabled = true;
      const result = await importSharedList(token);
      if (result.error) {
        importButton.disabled = false;
        notification(result.messages, 'alert-error');
        return;
      }
      notification(result.messages, 'alert-success');
      buttons.forEach(markAdded);
      importButton.textContent = 'All shows are on your list';
      importButton.classList.remove('btn-primary');
      importButton.classList.add('btn-outline');
      importButton.disabled = true;
    });
  }
};

type PickerShow = {
  id: number;
  name: string;
  imageMedium?: string | null;
};

const createPickRow = (show: PickerShow): HTMLLabelElement => {
  const label = document.createElement('label');
  label.className =
    'show-pick-row flex items-center gap-3 rounded-lg bg-base-100 p-3 cursor-pointer';
  label.dataset.showId = String(show.id);
  label.dataset.showName = show.name;

  const checkbox = document.createElement('input');
  checkbox.type = 'checkbox';
  checkbox.name = 'shows[]';
  checkbox.value = String(show.id);
  checkbox.checked = true;
  checkbox.className = 'checkbox checkbox-primary show-pick-checkbox';

  const name = document.createElement('span');
  name.className = 'grow min-w-0 truncate font-medium';
  name.textContent = show.name;

  if (show.imageMedium) {
    const image = document.createElement('img');
    image.src = show.imageMedium;
    image.alt = '';
    image.loading = 'lazy';
    image.className = 'w-10 h-14 object-cover rounded bg-base-200 shrink-0';
    label.append(checkbox, image, name);
    return label;
  }

  const placeholder = document.createElement('div');
  placeholder.className =
    'w-10 h-14 rounded bg-base-300 flex items-center justify-center text-base-content/40 text-xs shrink-0';
  placeholder.textContent = 'TV';

  label.append(checkbox, placeholder, name);
  return label;
};

const setupShowPicker = (reorder: ReorderHandle | null) => {
  const searchInput = document.getElementById('shared-list-show-search');
  const results = document.getElementById('shared-list-search-results');
  if (
    !(searchInput instanceof HTMLInputElement) ||
    !(results instanceof HTMLElement)
  ) {
    return;
  }

  const picker = searchInput.closest<HTMLElement>('[data-picker-mode]');
  const mode = picker?.dataset.pickerMode;
  const listToken = picker?.dataset.listToken;
  const selectedContainer = document.getElementById('selected-shows');

  let controller: AbortController | null = null;

  const hideResults = () => {
    results.replaceChildren();
    results.classList.add('hidden');
    results.classList.remove('flex');
  };

  const chooseShow = async (show: PickerShow, button: HTMLButtonElement) => {
    hideResults();
    searchInput.value = '';

    if (mode === 'select' && selectedContainer) {
      const existing = selectedContainer.querySelector<HTMLElement>(
        `.show-pick-row[data-show-id="${show.id}"]`,
      );
      if (existing) {
        const checkbox = existing.querySelector<HTMLInputElement>(
          'input[type="checkbox"]',
        );
        if (checkbox) {
          checkbox.checked = true;
        }
        existing.scrollIntoView({ block: 'nearest' });
      } else {
        selectedContainer.append(createPickRow(show));
      }
      return;
    }

    if (mode === 'add' && listToken) {
      if (reorder?.hasShow(show.id)) {
        notification(['This show is already in the list'], 'alert-info');
        return;
      }
      button.disabled = true;
      const result = await addSharedListShow(listToken, show.id);
      if (result.error) {
        button.disabled = false;
        notification(result.messages, 'alert-error');
        return;
      }
      const addedShow = result.body?.show ?? show;
      const item = reorder?.appendItem(addedShow);
      if (!item) {
        window.location.reload();
        return;
      }
      notification([`${addedShow.name} added`], 'alert-success');
    }
  };

  const createResult = (show: PickerShow): HTMLLIElement => {
    const item = document.createElement('li');
    const button = document.createElement('button');
    button.type = 'button';
    button.className =
      'flex w-full items-center justify-between gap-2 rounded-lg p-2 text-left hover:bg-base-200';

    const name = document.createElement('span');
    name.className = 'max-w-80 truncate';
    name.textContent = show.name;

    const action = document.createElement('span');
    action.textContent = mode === 'add' ? '+' : '→';

    button.append(name, action);
    button.addEventListener('click', () => {
      void chooseShow(show, button);
    });
    item.append(button);
    return item;
  };

  const renderResults = async (value: string) => {
    controller?.abort();
    const query = value.trim();
    if (query === '') {
      hideResults();
      return;
    }

    const currentController = new AbortController();
    controller = currentController;
    results.replaceChildren(createSearchMessage('Searching...'));
    results.classList.remove('hidden');
    results.classList.add('flex');

    try {
      const response = await get(
        `/search?query=${encodeURIComponent(query)}`,
        currentController.signal,
      );
      if (currentController.signal.aborted) {
        return;
      }
      if (response.error) {
        hideResults();
        notification(response.messages, 'alert-error');
        return;
      }

      const shows = response.body?.result ?? [];
      results.replaceChildren();
      if (shows.length === 0) {
        results.append(createSearchMessage(`No match found for "${query}"`));
        return;
      }
      shows.forEach(show => results.append(createResult(show)));
    } catch {
      if (!currentController.signal.aborted) {
        hideResults();
      }
    }
  };

  const debouncedSearch = debounce((value: string) => {
    void renderResults(value);
  });

  searchInput.addEventListener('input', () => {
    debouncedSearch(searchInput.value);
  });

  document.addEventListener('click', event => {
    if (!(event.target instanceof Node)) {
      return;
    }
    if (!picker?.contains(event.target)) {
      hideResults();
    }
  });
};

const setupReorder = (): ReorderHandle | null => {
  const list = document.getElementById('shared-list-items');
  if (!(list instanceof HTMLElement)) {
    return null;
  }
  const listToken = list.dataset.listToken;
  if (!listToken) {
    return null;
  }
  const template = document.getElementById('shared-list-item-template');

  const getItems = () =>
    Array.from(list.querySelectorAll<HTMLLIElement>('li[data-show-id]'));

  const orderSignature = () =>
    getItems()
      .map(item => item.dataset.showId ?? '')
      .join(',');

  let dragItem: HTMLLIElement | null = null;
  let dragStartOrder = '';
  let saving = false;

  const updateCount = () => {
    const count = document.getElementById('shared-list-count');
    if (count) {
      count.textContent = String(getItems().length);
    }
  };

  const updateButtons = () => {
    const items = getItems();
    updateCount();
    items.forEach((item, index) => {
      const up = item.querySelector<HTMLButtonElement>('.move-up');
      const down = item.querySelector<HTMLButtonElement>('.move-down');
      const remove = item.querySelector<HTMLButtonElement>('.remove-list-show');
      if (up) {
        up.disabled = index === 0;
      }
      if (down) {
        down.disabled = index === items.length - 1;
      }
      if (remove) {
        const isLast = items.length <= 1;
        remove.disabled = isLast;
        remove.title = isLast
          ? 'A list needs at least one show'
          : 'Remove from list';
      }
    });
  };

  const saveOrder = async () => {
    if (saving) {
      return;
    }
    saving = true;
    const showIds = getItems()
      .map(item => item.dataset.showId ?? '')
      .filter(id => id !== '');
    const result = await reorderSharedList(listToken, showIds);
    saving = false;
    if (result.error) {
      notification(result.messages, 'alert-error');
      window.location.reload();
      return;
    }
    dragStartOrder = orderSignature();
    notification(['Order saved'], 'alert-success');
  };

  const appendItem = (show: ListShow): HTMLLIElement | null => {
    if (!(template instanceof HTMLTemplateElement)) {
      return null;
    }
    const fragment = template.content.cloneNode(true) as DocumentFragment;
    const item = fragment.querySelector<HTMLLIElement>('li[data-show-id]');
    if (!item) {
      return null;
    }

    item.dataset.showId = String(show.id);
    item.dataset.showName = show.name;

    const handle = item.querySelector<HTMLButtonElement>('.drag-handle');
    if (handle) {
      handle.setAttribute('aria-label', `Drag to reorder ${show.name}`);
    }

    const image = item.querySelector<HTMLImageElement>('[data-row-image]');
    const placeholder = item.querySelector<HTMLElement>('[data-row-placeholder]');
    if (show.imageMedium && image) {
      image.src = show.imageMedium;
      image.classList.remove('hidden');
      placeholder?.remove();
    } else {
      image?.remove();
    }

    const link = item.querySelector<HTMLAnchorElement>('[data-row-link]');
    if (link) {
      link.href = `/shows/${encodeURIComponent(String(show.id))}-${encodeURIComponent(show.slug ?? '')}`;
      link.textContent = show.name;
    }

    const up = item.querySelector<HTMLButtonElement>('.move-up');
    if (up) {
      up.setAttribute('aria-label', `Move ${show.name} up`);
    }
    const down = item.querySelector<HTMLButtonElement>('.move-down');
    if (down) {
      down.setAttribute('aria-label', `Move ${show.name} down`);
    }
    const remove = item.querySelector<HTMLButtonElement>('.remove-list-show');
    if (remove) {
      remove.dataset.showId = String(show.id);
      remove.dataset.showName = show.name;
      remove.setAttribute('aria-label', `Remove ${show.name} from list`);
    }

    list.append(item);
    updateButtons();
    return item;
  };

  list.addEventListener('click', event => {
    if (!(event.target instanceof Element)) {
      return;
    }

    const moveButton = event.target.closest<HTMLButtonElement>(
      '.move-up, .move-down',
    );
    if (moveButton && !moveButton.disabled) {
      const item = moveButton.closest<HTMLLIElement>('li[data-show-id]');
      if (!item) {
        return;
      }
      if (moveButton.classList.contains('move-up')) {
        const previous = item.previousElementSibling;
        if (previous instanceof HTMLLIElement) {
          list.insertBefore(item, previous);
        }
      } else {
        const next = item.nextElementSibling;
        if (next instanceof HTMLLIElement) {
          list.insertBefore(next, item);
        }
      }
      updateButtons();
      void saveOrder();
      return;
    }

    const removeButton = event.target.closest<HTMLButtonElement>(
      '.remove-list-show',
    );
    if (removeButton && !removeButton.disabled) {
      const showId = removeButton.dataset.showId;
      if (!showId) {
        return;
      }
      const name = removeButton.dataset.showName?.trim() || 'this show';
      void (async () => {
        const confirmed = await confirmDialog({
          title: `Remove "${name}" from the list?`,
          message: 'It will no longer appear on the shared link.',
          confirmLabel: 'Remove',
          danger: true,
        });
        if (!confirmed) {
          return;
        }
        removeButton.disabled = true;
        const result = await removeSharedListShow(listToken, showId);
        if (result.error) {
          removeButton.disabled = false;
          notification(result.messages, 'alert-error');
          return;
        }
        const item = removeButton.closest<HTMLLIElement>('li[data-show-id]');
        if (!item) {
          window.location.reload();
          return;
        }
        item.remove();
        updateButtons();
        notification([`${name} removed`], 'alert-info');
      })();
    }
  });

  list.addEventListener('dragstart', event => {
    if (!(event.target instanceof Element) || !event.dataTransfer) {
      return;
    }
    const handle = event.target.closest<HTMLElement>('.drag-handle');
    if (!handle) {
      return;
    }
    const item = handle.closest<HTMLLIElement>('li[data-show-id]');
    if (!item) {
      return;
    }
    dragItem = item;
    dragStartOrder = orderSignature();
    event.dataTransfer.effectAllowed = 'move';
    event.dataTransfer.setData('text/plain', item.dataset.showId ?? '');
    item.classList.add('opacity-50');
  });

  list.addEventListener('dragend', () => {
    if (!dragItem) {
      return;
    }
    dragItem.classList.remove('opacity-50');
    dragItem = null;
    updateButtons();
    if (orderSignature() !== dragStartOrder) {
      void saveOrder();
    }
  });

  list.addEventListener('dragover', event => {
    if (!dragItem) {
      return;
    }
    event.preventDefault();
    if (event.dataTransfer) {
      event.dataTransfer.dropEffect = 'move';
    }
    if (!(event.target instanceof Element)) {
      return;
    }
    const overItem = event.target.closest<HTMLLIElement>('li[data-show-id]');
    if (!overItem || overItem === dragItem) {
      return;
    }
    const rect = overItem.getBoundingClientRect();
    const midpoint = rect.top + rect.height / 2;
    if (event.clientY < midpoint) {
      list.insertBefore(dragItem, overItem);
    } else {
      list.insertBefore(dragItem, overItem.nextSibling);
    }
  });

  list.addEventListener('drop', event => {
    if (dragItem) {
      event.preventDefault();
    }
  });

  updateButtons();

  return {
    hasShow: showId =>
      getItems().some(item => item.dataset.showId === String(showId)),
    appendItem,
  };
};
