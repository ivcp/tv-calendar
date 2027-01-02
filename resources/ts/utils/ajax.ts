import { Actor, Result } from '../types';

async function addShow(showId: string): Promise<Result> {
  try {
    return await getResult(`/showlist`, 'POST', { showId });
  } catch (error) {
    return { error: true, messages: ['something went wrong'] };
  }
}

async function get(url: string, signal?: AbortSignal): Promise<Result> {
  try {
    return await getResult(url, 'GET', undefined, signal);
  } catch (error) {
    if (isAbortError(error)) {
      throw error;
    }
    return { error: true, messages: ['something went wrong'] };
  }
}

function isAbortError(error: unknown): boolean {
  return (
    typeof error === 'object' &&
    error !== null &&
    (error as { name?: unknown }).name === 'AbortError'
  );
}

async function removeShow(showId: string): Promise<Result> {
  const method = 'DELETE';
  try {
    return await getResult(`/showlist/${showId}`, method, {
      _METHOD: method,
    });
  } catch (error) {
    return { error: true, messages: ['something went wrong'] };
  }
}

async function resendEmail(): Promise<Result> {
  try {
    return await getResult(`/verify`, 'POST');
  } catch (error) {
    return { error: true, messages: ['something went wrong'] };
  }
}
async function deleteProfile(): Promise<Result> {
  try {
    return await getResult(`/profile`, 'DELETE', {
      _METHOD: 'DELETE',
    });
  } catch (error) {
    return { error: true, messages: ['something went wrong'] };
  }
}
async function setStartOfWeekSunday(start: boolean): Promise<Result> {
  try {
    return await getResult(`/profile`, 'PATCH', {
      _METHOD: 'PATCH',
      startOfWeekSunday: start,
    });
  } catch (error) {
    return { error: true, messages: ['something went wrong'] };
  }
}

async function setShowHoverDetails(enabled: boolean): Promise<Result> {
  try {
    return await getResult(`/profile`, 'PATCH', {
      _METHOD: 'PATCH',
      showHoverDetails: enabled,
    });
  } catch (error) {
    return { error: true, messages: ['something went wrong'] };
  }
}

async function setNotificationTime(time: string): Promise<Result> {
  try {
    return await getResult(`/profile`, 'PATCH', {
      _METHOD: 'PATCH',
      notificationTime: time,
    });
  } catch (error) {
    return { error: true, messages: ['something went wrong'] };
  }
}

async function setCalendarWeightLevels(
  popularWeightLevel: string,
  premieresWeightLevel: string,
): Promise<Result> {
  try {
    return await getResult(`/profile`, 'PATCH', {
      _METHOD: 'PATCH',
      popularWeightLevel,
      premieresWeightLevel,
    });
  } catch (error) {
    return { error: true, messages: ['something went wrong'] };
  }
}

async function setIcsFeedAction(
  action: 'generate' | 'regenerate' | 'disable',
): Promise<Result> {
  try {
    return await getResult(`/profile`, 'PATCH', {
      _METHOD: 'PATCH',
      icsFeedAction: action,
    });
  } catch (error) {
    return { error: true, messages: ['something went wrong'] };
  }
}

async function setIcsNotificationsOnly(enabled: boolean): Promise<Result> {
  try {
    return await getResult(`/profile`, 'PATCH', {
      _METHOD: 'PATCH',
      icsNotificationsOnly: enabled,
    });
  } catch (error) {
    return { error: true, messages: ['something went wrong'] };
  }
}

async function setCalendarGenres(
  tab: 'popular' | 'premieres',
  genres: string[],
): Promise<Result> {
  try {
    return await getResult(`/profile`, 'PATCH', {
      _METHOD: 'PATCH',
      tab,
      genres,
    });
  } catch (error) {
    return { error: true, messages: ['something went wrong'] };
  }
}

async function setCalendarNetworks(
  tab: 'popular' | 'premieres',
  networks: string[],
): Promise<Result> {
  try {
    return await getResult(`/profile`, 'PATCH', {
      _METHOD: 'PATCH',
      tab,
      networks,
    });
  } catch (error) {
    return { error: true, messages: ['something went wrong'] };
  }
}

async function setCalendarCountries(
  tab: 'popular' | 'premieres',
  countries: string[],
): Promise<Result> {
  try {
    return await getResult(`/profile`, 'PATCH', {
      _METHOD: 'PATCH',
      tab,
      countries,
    });
  } catch (error) {
    return { error: true, messages: ['something went wrong'] };
  }
}

async function fetchCountries(signal?: AbortSignal): Promise<string[]> {
  const response = await fetch('/countries', {
    signal,
    headers: { 'X-Requested-With': 'XMLHttpRequest' },
  });
  if (!response.ok) {
    throw new Error('Country fetch failed');
  }
  return (await response.json()) as string[];
}

async function searchNetworks(
  query: string,
  signal?: AbortSignal,
): Promise<string[]> {
  const response = await fetch(
    `/networks?${new URLSearchParams({ q: query })}`,
    {
      signal,
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
    },
  );
  if (!response.ok) {
    throw new Error('Network search failed');
  }
  return (await response.json()) as string[];
}

async function enableNtfyNotifications(
  password: string,
  confirmPassword: string,
): Promise<Result> {
  try {
    return await getResult(`/profile`, 'PATCH', {
      _METHOD: 'PATCH',
      notificationsPassword: password,
      confirmNotificationsPassword: confirmPassword,
    });
  } catch (error) {
    return { error: true, messages: ['something went wrong'] };
  }
}

async function enableDiscordNotifications(
  discordWebhookUrl: string,
): Promise<Result> {
  try {
    return await getResult(`/profile`, 'PATCH', {
      _METHOD: 'PATCH',
      discordWebhookUrl,
    });
  } catch (error) {
    return { error: true, messages: ['something went wrong'] };
  }
}

async function enableTelegramNotifications(
  telegramChatId: string,
): Promise<Result> {
  try {
    return await getResult(`/profile`, 'PATCH', {
      _METHOD: 'PATCH',
      telegramChatId,
    });
  } catch (error) {
    return { error: true, messages: ['something went wrong'] };
  }
}

async function disableNtfyNotifications(): Promise<Result> {
  try {
    return await getResult(`/profile`, 'PATCH', {
      _METHOD: 'PATCH',
      disableNtfyNotifications: true,
    });
  } catch (error) {
    return { error: true, messages: ['something went wrong'] };
  }
}

async function disableDiscordNotifications(): Promise<Result> {
  try {
    return await getResult(`/profile`, 'PATCH', {
      _METHOD: 'PATCH',
      disableDiscordNotifications: true,
    });
  } catch (error) {
    return { error: true, messages: ['something went wrong'] };
  }
}

async function disableTelegramNotifications(): Promise<Result> {
  try {
    return await getResult(`/profile`, 'PATCH', {
      _METHOD: 'PATCH',
      disableTelegramNotifications: true,
    });
  } catch (error) {
    return { error: true, messages: ['something went wrong'] };
  }
}

async function setNotificationEnabled(
  showId: string,
  notificationsEnabled: boolean,
): Promise<Result> {
  try {
    return await getResult(`/showlist/${showId}`, 'PATCH', {
      _METHOD: 'PATCH',
      notificationsEnabled,
    });
  } catch (error) {
    return { error: true, messages: ['something went wrong'] };
  }
}

async function sendTestNtfy(): Promise<Result> {
  try {
    return await getResult(`/ntfy-test`, 'POST', {
      _METHOD: 'POST',
    });
  } catch (error) {
    return { error: true, messages: ['something went wrong'] };
  }
}

async function sendTestDiscord(): Promise<Result> {
  try {
    return await getResult(`/discord-test`, 'POST', {
      _METHOD: 'POST',
    });
  } catch (error) {
    return { error: true, messages: ['something went wrong'] };
  }
}

async function sendTestTelegram(): Promise<Result> {
  try {
    return await getResult(`/telegram-test`, 'POST', {
      _METHOD: 'POST',
    });
  } catch (error) {
    return { error: true, messages: ['something went wrong'] };
  }
}

async function logoutEverywhere(): Promise<Result> {
  try {
    return await getResult(`/logout-everywhere`, 'POST', {});
  } catch (error) {
    return { error: true, messages: ['something went wrong'] };
  }
}

async function deleteSharedList(listId: string | number): Promise<Result> {
  try {
    return await getResult(`/lists/${listId}`, 'DELETE', {
      _METHOD: 'DELETE',
    });
  } catch (error) {
    return { error: true, messages: ['something went wrong'] };
  }
}

async function reorderSharedList(
  listId: string | number,
  showIds: string[],
): Promise<Result> {
  try {
    return await getResult(`/lists/${listId}/order`, 'PATCH', {
      _METHOD: 'PATCH',
      shows: showIds,
    });
  } catch (error) {
    return { error: true, messages: ['something went wrong'] };
  }
}

async function addSharedListShow(
  listId: string | number,
  showId: string | number,
): Promise<Result> {
  try {
    return await getResult(`/lists/${listId}/shows`, 'POST', { showId });
  } catch (error) {
    return { error: true, messages: ['something went wrong'] };
  }
}

async function removeSharedListShow(
  listId: string | number,
  showId: string | number,
): Promise<Result> {
  try {
    return await getResult(
      `/lists/${listId}/shows/${showId}`,
      'DELETE',
      { _METHOD: 'DELETE' },
    );
  } catch (error) {
    return { error: true, messages: ['something went wrong'] };
  }
}

async function importSharedList(listToken: string): Promise<Result> {
  try {
    return await getResult(`/l/${listToken}/import`, 'POST', {});
  } catch (error) {
    return { error: true, messages: ['something went wrong'] };
  }
}

async function getStarring(url: string): Promise<Result> {
  try {
    const response = await fetch(url);
    if (!response.ok) {
      return { error: true, messages: ['something went wrong'] };
    }
    const json = await response.json();
    const starring = json.slice(0, 3).map((actor: Actor) => actor.person.name);
    return { error: false, messages: starring };
  } catch (error) {
    return { error: true, messages: ['something went wrong'] };
  }
}

async function getResult(
  url: string,
  method: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE',
  body: object | undefined = undefined,
  signal?: AbortSignal,
): Promise<Result> {
  const response = await fetch(url, {
    method: method !== 'GET' ? 'POST' : method,
    signal,
    headers: {
      'Content-Type': 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
    },
    body:
      body || url === '/verify'
        ? JSON.stringify({
            ...body,
            ...getCsrfFields(),
          })
        : null,
  });
  if (!response.ok) {
    if ([400, 403, 404, 422, 429].includes(response.status)) {
      const json = await response.json();
      if (response.status === 422) {
        const errors = json.errors ?? {};
        const messages =
          url === '/profile'
            ? Object.values(errors)
            : Array.isArray(errors.showId)
              ? errors.showId
              : Object.values(errors).flat();
        return { error: true, messages };
      }
      return { error: true, messages: [json.msg] };
    }
    return { error: true, messages: ['something went wrong'] };
  }

  const json = await response.json();
  if (method === 'GET') {
    return { error: false, messages: [], body: json };
  }
  return { error: false, messages: [json.msg], body: json };
}

function getCsrfFields(): object {
  const csrfNameField = document.querySelector('#csrfName') as HTMLMetaElement;
  const csrfValueField = document.querySelector(
    '#csrfValue',
  ) as HTMLMetaElement;
  if (csrfNameField && csrfValueField) {
    const csrfNameKey = csrfNameField.getAttribute('name');
    const csrfName = csrfNameField.content;
    const csrfValueKey = csrfValueField.getAttribute('name');
    const csrfValue = csrfValueField.content;
    if (csrfNameKey && csrfValueKey) {
      return {
        [csrfNameKey]: csrfName,
        [csrfValueKey]: csrfValue,
      };
    }
  }
  return {};
}

export {
  addShow,
  removeShow,
  get,
  isAbortError,
  resendEmail,
  deleteProfile,
  setStartOfWeekSunday,
  setShowHoverDetails,
  setCalendarWeightLevels,
  setIcsFeedAction,
  setIcsNotificationsOnly,
  setCalendarGenres,
  setCalendarNetworks,
  setCalendarCountries,
  fetchCountries,
  searchNetworks,
  enableNtfyNotifications,
  enableDiscordNotifications,
  enableTelegramNotifications,
  disableNtfyNotifications,
  disableDiscordNotifications,
  disableTelegramNotifications,
  setNotificationTime,
  setNotificationEnabled,
  sendTestNtfy,
  sendTestDiscord,
  sendTestTelegram,
  logoutEverywhere,
  getStarring,
  deleteSharedList,
  reorderSharedList,
  addSharedListShow,
  removeSharedListShow,
  importSharedList,
};
