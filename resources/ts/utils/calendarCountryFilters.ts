import { fetchCountries, setCalendarCountries } from './ajax';
import { notification } from './notification';
import { Schedule } from '../types';

type CountryTab = Extract<Schedule, 'popular' | 'premieres'>;

const TOP_COUNT = 10;

function initCalendarCountryFilters(
  onSaved?: (tab: CountryTab) => Promise<void> | void,
) {
  const filters = Array.from(
    document.querySelectorAll<HTMLElement>('[data-country-filter]'),
  );
  if (filters.length === 0) {
    return;
  }

  const components = filters.flatMap(filter => {
    const tab = filter.dataset.countryFilter;
    if (tab !== 'popular' && tab !== 'premieres') {
      return [];
    }

    const optionsContainer = filter.querySelector<HTMLElement>(
      '[data-country-options]',
    );
    const selectedValuesContainer = filter.querySelector<HTMLElement>(
      '[data-country-selected-values]',
    );
    const loadMoreButton = filter.querySelector<HTMLButtonElement>(
      '[data-country-load-more]',
    );
    const loadMoreLabel = filter.querySelector<HTMLElement>(
      '[data-country-load-more-label]',
    );
    const loadMoreIcon = filter.querySelector<SVGElement>(
      '[data-country-load-more-icon]',
    );
    const applyButton = filter.querySelector<HTMLButtonElement>(
      '[data-country-filter-apply]',
    );
    const clearButton = filter.querySelector<HTMLButtonElement>(
      '[data-country-filter-clear]',
    );
    const noCountryCheckbox = filter.querySelector<HTMLInputElement>(
      '[data-country-no-country]',
    );

    if (
      !optionsContainer ||
      !selectedValuesContainer ||
      !loadMoreButton ||
      !applyButton ||
      !clearButton ||
      !noCountryCheckbox
    ) {
      return [];
    }

    const canCustomize = filter.dataset.canCustomize === 'true';
    let selected = new Set(
      Array.from(
        selectedValuesContainer.querySelectorAll<HTMLInputElement>(
          'input[type="hidden"]',
        ),
      ).map(input => input.value),
    );
    let saved = new Set(selected);
    let countries: string[] = [];
    let expanded = false;
    let loaded = false;
    let saving = false;

    const render = () => {
      if (!loaded) {
        return;
      }

      const visible = expanded
        ? countries
        : [
            ...countries.slice(0, TOP_COUNT),
            ...countries.slice(TOP_COUNT).filter(country => selected.has(country)),
          ];

      optionsContainer.replaceChildren();
      visible.forEach(country => {
        const label = document.createElement('label');
        label.className = 'flex cursor-pointer items-center gap-2 text-xs';

        const checkbox = document.createElement('input');
        checkbox.type = 'checkbox';
        checkbox.name = `${tab}-countries`;
        checkbox.value = country;
        checkbox.className = 'checkbox checkbox-xs';
        checkbox.checked = selected.has(country);
        checkbox.disabled = saving || !canCustomize;

        const name = document.createElement('span');
        name.textContent = country;

        label.append(checkbox, name);
        optionsContainer.append(label);
      });

      applyButton.disabled = saving || !canCustomize;
      clearButton.disabled = saving || !canCustomize;
      noCountryCheckbox.checked = selected.has(noCountryCheckbox.value);
      noCountryCheckbox.disabled = saving || !canCustomize;

      loadMoreButton.classList.toggle('hidden', countries.length <= TOP_COUNT);
      const remaining = countries.length - visible.length;
      if (loadMoreLabel) {
        loadMoreLabel.textContent = expanded
          ? 'Show less'
          : remaining > 0
            ? `Load more (${remaining} more)`
            : 'Load more';
      }
      loadMoreIcon?.classList.toggle('rotate-180', expanded);
    };

    const showError = () => {
      optionsContainer.replaceChildren();
      const message = document.createElement('p');
      message.className = 'text-xs text-error';
      message.textContent = "Couldn't load countries. Reopen to retry.";
      optionsContainer.append(message);
    };

    const save = async (nextCountries: string[]) => {
      const previousCountries = new Set(saved);
      saving = true;
      render();

      const response = await setCalendarCountries(tab, nextCountries);
      if (response.error) {
        selected = previousCountries;
        saving = false;
        render();
        notification(response.messages.flat(), 'alert-error');
        return;
      }

      saved = new Set(nextCountries);
      saving = false;
      render();
      notification(response.messages, 'alert-success');
      await onSaved?.(tab);
    };

    optionsContainer.addEventListener('change', event => {
      const checkbox = event.target as HTMLInputElement;
      if (checkbox.type !== 'checkbox') {
        return;
      }
      if (checkbox.checked) {
        selected.add(checkbox.value);
      } else {
        selected.delete(checkbox.value);
      }
    });

    noCountryCheckbox.addEventListener('change', () => {
      if (noCountryCheckbox.checked) {
        selected.add(noCountryCheckbox.value);
      } else {
        selected.delete(noCountryCheckbox.value);
      }
    });

    loadMoreButton.addEventListener('click', () => {
      expanded = !expanded;
      render();
    });

    applyButton.addEventListener('click', () => {
      void save(Array.from(selected));
    });

    clearButton.addEventListener('click', () => {
      selected.clear();
      render();
      void save([]);
    });

    return [
      {
        setCountries(list: string[]) {
          if (loaded) {
            return;
          }
          countries = list;
          loaded = true;
          render();
        },
        showError,
      },
    ];
  });

  let countriesPromise: Promise<string[]> | null = null;
  const ensureCountriesLoaded = () => {
    if (!countriesPromise) {
      countriesPromise = fetchCountries().catch(error => {
        countriesPromise = null;
        throw error;
      });
    }

    return countriesPromise
      .then(list => {
        components.forEach(component => component.setCountries(list));
      })
      .catch(() => {
        components.forEach(component => component.showError());
      });
  };

  const detailsList = Array.from(
    document.querySelectorAll<HTMLDetailsElement>(
      '[data-country-filters-details]',
    ),
  );

  if (detailsList.length === 0) {
    void ensureCountriesLoaded();
  } else {
    detailsList.forEach(details => {
      details.addEventListener('toggle', () => {
        if (details.open) {
          void ensureCountriesLoaded();
        }
      });
      if (details.open) {
        void ensureCountriesLoaded();
      }
    });
  }
}

export { initCalendarCountryFilters };
