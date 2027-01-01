import { isAbortError, searchNetworks, setCalendarNetworks } from './ajax';
import { notification } from './notification';
import { Schedule } from '../types';

type NetworkTab = Extract<Schedule, 'popular' | 'premieres'>;

function initCalendarNetworkFilters(
  onSaved?: (tab: NetworkTab) => Promise<void> | void,
) {
  document
    .querySelectorAll<HTMLElement>('[data-network-filter]')
    .forEach(filter => {
      const tab = filter.dataset.networkFilter;
      if (tab !== 'popular' && tab !== 'premieres') {
        return;
      }

      const selectedContainer = filter.querySelector<HTMLElement>(
        '[data-network-selected]',
      );
      const emptyMessage = filter.querySelector<HTMLElement>(
        '[data-network-empty]',
      );
      const searchInput = filter.querySelector<HTMLInputElement>(
        '[data-network-search]',
      );
      const resultsContainer = filter.querySelector<HTMLElement>(
        '[data-network-results]',
      );
      const applyButton = filter.querySelector<HTMLButtonElement>(
        '[data-network-filter-apply]',
      );
      const clearButton = filter.querySelector<HTMLButtonElement>(
        '[data-network-filter-clear]',
      );

      if (
        !selectedContainer ||
        !searchInput ||
        searchInput.disabled ||
        !resultsContainer ||
        !applyButton ||
        !clearButton
      ) {
        return;
      }

      let selectedNetworks = new Set(
        Array.from(
          selectedContainer.querySelectorAll<HTMLInputElement>(
            'input[type="checkbox"]',
          ),
        )
          .filter(checkbox => checkbox.checked)
          .map(checkbox => checkbox.value),
      );
      let savedNetworks = new Set(selectedNetworks);
      let searchTimer: number | undefined;
      let searchController: AbortController | null = null;

      const createNetworkLabel = (network: string): HTMLLabelElement => {
        const label = document.createElement('label');
        label.className =
          'badge badge-outline max-w-full cursor-pointer gap-1.5 py-3 text-xs font-normal';

        const checkbox = document.createElement('input');
        checkbox.type = 'checkbox';
        checkbox.name = `${tab}-networks`;
        checkbox.value = network;
        checkbox.className = 'checkbox checkbox-xs';
        checkbox.checked = true;

        const name = document.createElement('span');
        name.className = 'max-w-36 truncate';
        name.textContent = network;

        label.append(checkbox, name);
        return label;
      };

      const renderSelected = () => {
        selectedContainer.replaceChildren();
        Array.from(selectedNetworks)
          .sort((a, b) => a.localeCompare(b))
          .forEach(network => {
            selectedContainer.append(createNetworkLabel(network));
          });
        selectedContainer.classList.toggle(
          'hidden',
          selectedNetworks.size === 0,
        );
        emptyMessage?.classList.toggle(
          'hidden',
          selectedNetworks.size > 0,
        );
      };

      const renderResults = (networks: string[]) => {
        resultsContainer.replaceChildren();
        resultsContainer.classList.toggle('hidden', networks.length === 0);

        networks.forEach(network => {
          const label = document.createElement('label');
          label.className =
            'flex cursor-pointer items-center gap-2 text-xs';

          const checkbox = document.createElement('input');
          checkbox.type = 'checkbox';
          checkbox.value = network;
          checkbox.className = 'checkbox checkbox-xs';
          checkbox.checked = selectedNetworks.has(network);

          const name = document.createElement('span');
          name.textContent = network;

          label.append(checkbox, name);
          resultsContainer.append(label);
        });
      };

      selectedContainer.addEventListener('change', event => {
        const checkbox = event.target as HTMLInputElement;
        if (checkbox.type !== 'checkbox') {
          return;
        }
        if (checkbox.checked) {
          selectedNetworks.add(checkbox.value);
        } else {
          selectedNetworks.delete(checkbox.value);
        }
        renderSelected();
      });

      resultsContainer.addEventListener('change', event => {
        const checkbox = event.target as HTMLInputElement;
        if (checkbox.type !== 'checkbox') {
          return;
        }
        if (checkbox.checked) {
          selectedNetworks.add(checkbox.value);
        } else {
          selectedNetworks.delete(checkbox.value);
        }
        renderSelected();
      });

      searchInput.addEventListener('input', () => {
        window.clearTimeout(searchTimer);
        searchController?.abort();
        searchController = null;

        const query = searchInput.value.trim();
        if (query.length < 2) {
          resultsContainer.replaceChildren();
          resultsContainer.classList.add('hidden');
          return;
        }

        searchTimer = window.setTimeout(async () => {
          const controller = new AbortController();
          searchController = controller;

          try {
            const networks = await searchNetworks(query, controller.signal);
            if (controller.signal.aborted) {
              return;
            }
            renderResults(networks);
          } catch (error) {
            if (isAbortError(error)) {
              return;
            }
            renderResults([]);
          }
        }, 200);
      });

      const setControlsDisabled = (disabled: boolean) => {
        applyButton.disabled = disabled;
        clearButton.disabled = disabled;
        searchInput.disabled = disabled;
        selectedContainer
          .querySelectorAll<HTMLInputElement>('input[type="checkbox"]')
          .forEach(checkbox => {
            checkbox.disabled = disabled;
          });
      };

      const save = async (networks: string[]) => {
        const previousNetworks = new Set(savedNetworks);
        setControlsDisabled(true);

        const response = await setCalendarNetworks(tab, networks);
        if (response.error) {
          selectedNetworks = previousNetworks;
          renderSelected();
          setControlsDisabled(false);
          notification(response.messages.flat(), 'alert-error');
          return;
        }

        savedNetworks = new Set(networks);
        setControlsDisabled(false);
        notification(response.messages, 'alert-success');
        await onSaved?.(tab);
      };

      applyButton.addEventListener('click', () => {
        void save(Array.from(selectedNetworks));
      });

      clearButton.addEventListener('click', () => {
        selectedNetworks.clear();
        renderSelected();
        renderResults([]);
        void save([]);
      });
    });
}

export { initCalendarNetworkFilters };
