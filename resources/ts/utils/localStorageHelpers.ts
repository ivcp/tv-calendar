import { ConsentValue, Schedule } from '../types';

const getLocalShowlist = (): string[] => {
  const showlist = window.localStorage.getItem('showlist');
  if (showlist) {
    return JSON.parse(showlist) as string[];
  }
  return [];
};

const setLocalShowList = (list: string[]) =>
  window.localStorage.setItem('showlist', JSON.stringify(list));

const setMakeAccountSeen = (isSeen: boolean) =>
  window.localStorage.setItem(
    'make-account-prompt-seen',
    JSON.stringify(isSeen),
  );

const isMakeAccountSeen = (): boolean => {
  const seen = window.localStorage.getItem('make-account-prompt-seen');
  if (!seen) {
    return false;
  }
  return JSON.parse(seen) as boolean;
};

const getSavedTheme = (): boolean | null => {
  const savedTheme = localStorage.getItem('theme-light');
  if (!savedTheme) {
    return null;
  }
  return JSON.parse(savedTheme) as boolean;
};

const setTheme = (isLight: boolean) =>
  localStorage.setItem('theme-light', JSON.stringify(isLight));

const getLocalHoverDetails = (): boolean => {
  const saved = window.localStorage.getItem('show-hover-details');
  if (!saved) {
    return false;
  }
  try {
    return JSON.parse(saved) === true;
  } catch {
    return false;
  }
};

const setLocalHoverDetails = (enabled: boolean) =>
  window.localStorage.setItem(
    'show-hover-details',
    JSON.stringify(enabled),
  );

const getSchedule = (): Schedule | null => {
  const schedule = window.localStorage.getItem('calendar-schedule');
  if (
    schedule === 'user' ||
    schedule === 'popular' ||
    schedule === 'premieres'
  ) {
    return schedule;
  }
  return null;
};

const setSchedule = (schedule: Schedule) =>
  window.localStorage.setItem('calendar-schedule', schedule);

const setCookieConsent = (cookieConsent: ConsentValue) =>
  window.localStorage.setItem('cookie_consent', JSON.stringify(cookieConsent));

const getCookieConsent = (): ConsentValue | null => {
  const consent = localStorage.getItem('cookie_consent');
  if (!consent) {
    return null;
  }
  return JSON.parse(consent);
};

export {
  getLocalShowlist,
  setLocalShowList,
  setMakeAccountSeen,
  isMakeAccountSeen,
  getSavedTheme,
  setTheme,
  getLocalHoverDetails,
  setLocalHoverDetails,
  getSchedule,
  setSchedule,
  setCookieConsent,
  getCookieConsent,
};
