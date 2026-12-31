import { Schedule } from '../types';
import { setCalendarGenres } from './ajax';
import { notification } from './notification';

type GenreTab = Extract<Schedule, 'popular' | 'premieres'>;

function initCalendarGenreFilters(
  onSaved?: (tab: GenreTab) => Promise<void> | void,
) {
  document
    .querySelectorAll<HTMLElement>('[data-genre-filter]')
    .forEach(filter => {
      const tab = filter.dataset.genreFilter;
      if (tab !== 'popular' && tab !== 'premieres') {
        return;
      }

      const checkboxes = Array.from(
        filter.querySelectorAll<HTMLInputElement>('input[type="checkbox"]'),
      );
      const applyButton = filter.querySelector<HTMLButtonElement>(
        '[data-genre-filter-apply]',
      );
      const clearButton = filter.querySelector<HTMLButtonElement>(
        '[data-genre-filter-clear]',
      );

      if (
        checkboxes.length === 0 ||
        checkboxes[0].disabled ||
        !applyButton ||
        !clearButton
      ) {
        return;
      }

      let savedGenres = checkboxes
        .filter(checkbox => checkbox.checked)
        .map(checkbox => checkbox.value);

      const setControlsDisabled = (disabled: boolean) => {
        applyButton.disabled = disabled;
        clearButton.disabled = disabled;
        checkboxes.forEach(checkbox => {
          checkbox.disabled = disabled;
        });
      };

      const save = async (genres: string[]) => {
        const previousGenres = savedGenres;
        setControlsDisabled(true);

        const response = await setCalendarGenres(tab, genres);
        if (response.error) {
          checkboxes.forEach(checkbox => {
            checkbox.checked = previousGenres.includes(checkbox.value);
          });
          setControlsDisabled(false);
          notification(response.messages.flat(), 'alert-error');
          return;
        }

        savedGenres = genres;
        setControlsDisabled(false);
        notification(response.messages, 'alert-success');
        await onSaved?.(tab);
      };

      applyButton.addEventListener('click', () => {
        const selectedGenres = checkboxes
          .filter(checkbox => checkbox.checked)
          .map(checkbox => checkbox.value);
        void save(selectedGenres);
      });

      clearButton.addEventListener('click', () => {
        checkboxes.forEach(checkbox => {
          checkbox.checked = false;
        });
        void save([]);
      });
    });
}

export { initCalendarGenreFilters };
