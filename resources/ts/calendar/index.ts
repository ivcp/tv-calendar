import { Episode, Schedule } from '../types';
import {
  isAbortError,
  setCalendarWeightLevels,
  setShowHoverDetails,
} from '../utils/ajax';
import { assertHtmlElement } from '../utils/assertElement';
import { notification } from '../utils/notification';
import { initCalendarGenreFilters } from '../utils/calendarGenreFilters';
import { initCalendarNetworkFilters } from '../utils/calendarNetworkFilters';
import { initCalendarCountryFilters } from '../utils/calendarCountryFilters';
import {
  getLocalHoverDetails,
  getLocalShowlist,
  getSchedule,
  setLocalHoverDetails,
  setLocalShowList,
  setSchedule,
} from '../utils/localStorageHelpers';
import { drawCalendar } from './drawCalendar';
import {
  setEpisodeHoverEnabled,
  setupEpisodeHoverCard,
} from './episodeHoverCard';
import { getCurrentYearMonth, getShows, markToday } from './helpers';
import { populateDates } from './populateDates';

const currentMonth = getCurrentYearMonth();
const path = window.location.pathname;
const timeZone = Intl.DateTimeFormat().resolvedOptions().timeZone;

const scheduleLabels: Record<Schedule, string> = {
  user: 'My Shows',
  popular: 'Popular',
  premieres: 'Premieres',
};

document.addEventListener('DOMContentLoaded', async () => {
  const userShowsBtn = document.getElementById('user-shows');
  assertHtmlElement(userShowsBtn);
  const popularShowsBtn = document.getElementById('popular-shows');
  assertHtmlElement(popularShowsBtn);
  const premieresShowsBtn = document.getElementById('premieres-shows');
  assertHtmlElement(premieresShowsBtn);

  const user = document.body.dataset.authenticated === 'true';
  const localShowlist = getLocalShowlist();
  if (user && localShowlist.length > 0) {
    setLocalShowList([]);
  }

  const calendarHoverDetailsToggle = document.getElementById(
    'calendar-hover-details',
  ) as HTMLInputElement | null;
  setupEpisodeHoverCard();
  if (calendarHoverDetailsToggle) {
    if (!user) {
      calendarHoverDetailsToggle.checked = getLocalHoverDetails();
    }
    setEpisodeHoverEnabled(calendarHoverDetailsToggle.checked);

    calendarHoverDetailsToggle.addEventListener('change', async () => {
      const enabled = calendarHoverDetailsToggle.checked;
      calendarHoverDetailsToggle.disabled = true;

      if (user) {
        const response = await setShowHoverDetails(enabled);
        if (response.error) {
          calendarHoverDetailsToggle.checked = !enabled;
          calendarHoverDetailsToggle.disabled = false;
          notification(response.messages.flat(), 'alert-error');
          return;
        }
        calendarHoverDetailsToggle.disabled = false;
        setEpisodeHoverEnabled(enabled);
        notification(response.messages, 'alert-success');
        return;
      }

      setLocalHoverDetails(enabled);
      calendarHoverDetailsToggle.disabled = false;
      setEpisodeHoverEnabled(enabled);
      notification(['settings saved'], 'alert-success');
    });
  } else {
    setEpisodeHoverEnabled(false);
  }

  let url: string;
  if (path === '/') {
    url = `${currentMonth}?tz=${timeZone}`;
    drawCalendar();
  } else {
    url = `${path}?tz=${timeZone}`;
    if (currentMonth === path.slice(1)) {
      markToday();
    }
  }

  const tabs: Record<Schedule, HTMLElement> = {
    user: userShowsBtn,
    popular: popularShowsBtn,
    premieres: premieresShowsBtn,
  };
  const calendar = document.getElementById('calendar');
  assertHtmlElement(calendar);
  const airingTodayContainer = document.getElementById(
    'airing-today-container',
  );
  assertHtmlElement(airingTodayContainer);
  const statusRegion = document.getElementById('calendar-status');

  const renderedSchedule =
    (document.documentElement.dataset.schedule as Schedule | undefined) ??
    'popular';

  /**
   * Highlights the selected tab immediately and dims the calendar while the
   * matching episodes are on their way. `null` clears the loading state.
   */
  const setBusy = (schedule: Schedule | null) => {
    (Object.keys(tabs) as Schedule[]).forEach(key => {
      const tab = tabs[key];
      const isLoading = schedule === key;
      tab.setAttribute('aria-busy', String(isLoading));
      tab.setAttribute('aria-disabled', String(isLoading));
    });
    [calendar, airingTodayContainer].forEach(element =>
      element.setAttribute('aria-busy', String(schedule !== null)),
    );
    if (statusRegion) {
      statusRegion.textContent =
        schedule === null
          ? ''
          : `Loading ${scheduleLabels[schedule]} schedule`;
    }
  };

  const selectTab = (schedule: Schedule) => {
    (Object.keys(tabs) as Schedule[]).forEach(key =>
      tabs[key].setAttribute('aria-selected', String(key === schedule)),
    );
    document.documentElement.dataset.schedule = schedule;
  };

  // Episodes for the whole page lifetime: month, timezone and showlist are
  // fixed here, so a schedule only needs to be fetched once.
  const cache = new Map<Schedule, Episode[]>();
  let currentSchedule: Schedule | null = null;
  let pendingSchedule: Schedule | null = null;
  let activeRequest: AbortController | null = null;
  let requestId = 0;

  const showSchedule = async (schedule: Schedule, force = false) => {
    // Ignore clicks on the tab that is already loading, or on the schedule
    // that is already on screen.
    if (!force) {
      if (pendingSchedule === schedule) {
        return;
      }
      if (pendingSchedule === null && schedule === currentSchedule) {
        return;
      }
    }

    activeRequest?.abort();
    activeRequest = null;

    const cached = cache.get(schedule);
    if (cached) {
      pendingSchedule = null;
      selectTab(schedule);
      setBusy(null);
      populateDates(cached, schedule === 'premieres');
      currentSchedule = schedule;
      setSchedule(schedule);
      return;
    }

    const controller = new AbortController();
    activeRequest = controller;
    pendingSchedule = schedule;
    const id = ++requestId;

    selectTab(schedule);
    setBusy(schedule);

    try {
      const episodes = await getShows(
        url,
        schedule,
        schedule === 'user' ? user : undefined,
        schedule === 'user' ? localShowlist : undefined,
        controller.signal,
      );

      // A newer click (or this request's own abort) makes this result stale.
      if (controller.signal.aborted || id !== requestId) {
        return;
      }

      if (episodes === null) {
        // The request failed; getShows has already notified the user. Keep the
        // previous calendar and tab instead of showing an empty month.
        selectTab(currentSchedule ?? renderedSchedule);
        return;
      }

      cache.set(schedule, episodes);
      populateDates(episodes, schedule === 'premieres');
      currentSchedule = schedule;
      setSchedule(schedule);
    } catch (error) {
      if (isAbortError(error)) {
        return;
      }
      throw error;
    } finally {
      if (id === requestId) {
        activeRequest = null;
        pendingSchedule = null;
        setBusy(null);
      }
    }
  };

  const guestWithSavedShows = !user && localShowlist.length > 0;
  const defaultSchedule: Schedule =
    userShowsBtn.hasAttribute('active') || guestWithSavedShows
      ? 'user'
      : 'popular';

  const savedSchedule = getSchedule();
  const canShowUserSchedule = user || localShowlist.length > 0;
  const initialSchedule =
    savedSchedule && (savedSchedule !== 'user' || canShowUserSchedule)
      ? savedSchedule
      : defaultSchedule;

  userShowsBtn.addEventListener('click', () => showSchedule('user'));
  popularShowsBtn.addEventListener('click', () => showSchedule('popular'));
  premieresShowsBtn.addEventListener('click', () => showSchedule('premieres'));

  const settingsContainer = document.getElementById('calendar-settings');
  const settingsButton = document.getElementById(
    'calendar-settings-btn',
  ) as HTMLButtonElement | null;
  const settingsPanel = document.getElementById('calendar-settings-panel');
  const popularWeightRadios = Array.from(
    document.querySelectorAll<HTMLInputElement>(
      'input[name="popular-weight-level"]',
    ),
  );
  const premieresWeightRadios = Array.from(
    document.querySelectorAll<HTMLInputElement>(
      'input[name="premieres-weight-level"]',
    ),
  );

  const setSettingsOpen = (open: boolean) => {
    settingsContainer?.classList.toggle('dropdown-open', open);
    settingsPanel?.classList.toggle('hidden', !open);
    settingsButton?.setAttribute('aria-expanded', String(open));
  };

  settingsButton?.addEventListener('click', event => {
    event.stopPropagation();
    setSettingsOpen(settingsPanel?.classList.contains('hidden') ?? false);
  });

  document.addEventListener('click', event => {
    if (
      settingsPanel &&
      !settingsPanel.classList.contains('hidden') &&
      settingsContainer &&
      !settingsContainer.contains(event.target as Node)
    ) {
      setSettingsOpen(false);
    }
  });

  document.addEventListener('keydown', event => {
    if (
      event.key === 'Escape' &&
      settingsPanel &&
      !settingsPanel.classList.contains('hidden')
    ) {
      setSettingsOpen(false);
      settingsButton?.focus();
    }
  });

  const settingsIndicator = document.getElementById(
    'calendar-settings-indicator',
  );

  const updateSettingsIndicator = () => {
    if (!settingsIndicator) {
      return;
    }

    const hasWeightChange = Array.from(
      document.querySelectorAll<HTMLInputElement>(
        'input[name="popular-weight-level"]:checked, input[name="premieres-weight-level"]:checked',
      ),
    ).some(radio => radio.value !== 'default');
    const hasGenreFilter =
      document.querySelector(
        'input[name="popular-genres"]:checked, input[name="premieres-genres"]:checked',
      ) !== null;
    const hasNetworkFilter =
      document.querySelector(
        'input[name="popular-networks"]:checked, input[name="premieres-networks"]:checked',
      ) !== null;
    const hasCountryFilter =
      document.querySelector(
        'input[name="popular-countries"]:checked, input[name="premieres-countries"]:checked',
      ) !== null;

    settingsIndicator.classList.toggle(
      'hidden',
      !(
        hasWeightChange ||
        hasGenreFilter ||
        hasNetworkFilter ||
        hasCountryFilter
      ),
    );
  };

  const checkedValue = (radios: HTMLInputElement[]) =>
    radios.find(radio => radio.checked)?.value;

  if (
    popularWeightRadios.length > 0 &&
    premieresWeightRadios.length > 0 &&
    !popularWeightRadios[0].disabled
  ) {
    let savedPopular = checkedValue(popularWeightRadios);
    let savedPremieres = checkedValue(premieresWeightRadios);

    const setRadiosDisabled = (disabled: boolean) => {
      [...popularWeightRadios, ...premieresWeightRadios].forEach(radio => {
        radio.disabled = disabled;
      });
    };

    const restoreSelection = (popular?: string, premieres?: string) => {
      popularWeightRadios.forEach(radio => {
        radio.checked = radio.value === popular;
      });
      premieresWeightRadios.forEach(radio => {
        radio.checked = radio.value === premieres;
      });
    };

    const handleCalendarWeightChange = async () => {
      const popular = checkedValue(popularWeightRadios);
      const premieres = checkedValue(premieresWeightRadios);
      if (!popular || !premieres) {
        return;
      }

      const previousPopular = savedPopular;
      const previousPremieres = savedPremieres;
      setRadiosDisabled(true);

      const response = await setCalendarWeightLevels(popular, premieres);
      if (response.error) {
        restoreSelection(previousPopular, previousPremieres);
        setRadiosDisabled(false);
        notification(response.messages.flat(), 'alert-error');
        return;
      }

      savedPopular = popular;
      savedPremieres = premieres;
      setRadiosDisabled(false);
      updateSettingsIndicator();
      notification(response.messages, 'alert-success');

      cache.clear();
      if (currentSchedule && currentSchedule !== 'user') {
        await showSchedule(currentSchedule, true);
      }
    };

    [...popularWeightRadios, ...premieresWeightRadios].forEach(radio => {
      radio.addEventListener('change', handleCalendarWeightChange);
    });
  }

  const refreshFilteredSchedule = async (
    tab: 'popular' | 'premieres',
  ) => {
    updateSettingsIndicator();
    cache.clear();
    if (currentSchedule === tab) {
      await showSchedule(tab, true);
    }
  };

  initCalendarGenreFilters(refreshFilteredSchedule);
  initCalendarNetworkFilters(refreshFilteredSchedule);
  initCalendarCountryFilters(refreshFilteredSchedule);

  await showSchedule(initialSchedule);
});
