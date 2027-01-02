import {
  deleteProfile,
  resendEmail,
  setStartOfWeekSunday,
  setShowHoverDetails,
  setCalendarWeightLevels,
  setIcsFeedAction,
  setIcsNotificationsOnly,
  enableNtfyNotifications,
  disableNtfyNotifications,
  setNotificationTime,
  sendTestNtfy,
  enableDiscordNotifications,
  disableDiscordNotifications,
  sendTestDiscord,
  enableTelegramNotifications,
  disableTelegramNotifications,
  sendTestTelegram,
  logoutEverywhere,
} from '../utils/ajax';
import {
  assertHtmlElement,
  assertFormElement,
  assertButtonElement,
} from '../utils/assertElement';
import { notification } from '../utils/notification';
import { confirmDialog } from '../utils/confirmDialog';
import { initCalendarGenreFilters } from '../utils/calendarGenreFilters';
import { initCalendarNetworkFilters } from '../utils/calendarNetworkFilters';
import { initCalendarCountryFilters } from '../utils/calendarCountryFilters';

document.addEventListener('DOMContentLoaded', async () => {
  const deleteProfileBtn = document.getElementById('delete-account');
  assertHtmlElement(deleteProfileBtn);
  const resendEmailBtn = document.getElementById('email-resend');
  const weekStartCheckbox = document.getElementById('weekstart');
  const hoverDetailsCheckbox = document.getElementById('hover-details');
  const popularWeightLevelSelect = document.getElementById(
    'popular-weight-level',
  ) as HTMLSelectElement | null;
  const premieresWeightLevelSelect = document.getElementById(
    'premieres-weight-level',
  ) as HTMLSelectElement | null;
  const notificationTimeSelect = document.getElementById('notification-time');
  const ntfyNotificationsToggle = document.getElementById(
    'ntfy-notifications-toggle',
  );
  const discordNotificationsToggle = document.getElementById(
    'discord-notifications-toggle',
  );
  const telegramNotificationsToggle = document.getElementById(
    'telegram-notifications-toggle',
  );
  const enableNtfyNotificationsForm = document.getElementById(
    'enable-ntfy-notifications-form',
  );
  const enableDiscordNotificationsForm = document.getElementById(
    'enable-discord-notifications-form',
  );
  const enableTelegramNotificationsForm = document.getElementById(
    'enable-telegram-notifications-form',
  );
  const ntfySubmitBtn = document.getElementById('ntfy-submit-btn');
  const discordSubmitBtn = document.getElementById('discord-submit-btn');
  const telegramSubmitBtn = document.getElementById('telegram-submit-btn');
  const testNtfyBtn = document.getElementById('test-ntfy');
  const testDiscordBtn = document.getElementById('test-discord-webhook');
  const testTelegramBtn = document.getElementById('test-telegram');
  const signOutEverywhereBtn = document.getElementById('sign-out-everywhere');
  const icsFeedUrlInput = document.getElementById(
    'ics-feed-url',
  ) as HTMLInputElement | null;
  const icsFeedCopyBtn = document.getElementById('ics-feed-copy');
  const icsFeedGenerateBtn = document.getElementById('ics-feed-generate');
  const icsFeedResetBtn = document.getElementById('ics-feed-reset');
  const icsFeedDisableBtn = document.getElementById('ics-feed-disable');
  const icsNotificationsOnlyToggle = document.getElementById(
    'ics-notifications-only',
  ) as HTMLInputElement | null;

  const ntfyNotificationsSettingsContent = document.getElementById(
    'ntfy-notifications-settings-content',
  );
  const discordNotificationsSettingsContent = document.getElementById(
    'discord-notifications-settings-content',
  );
  const telegramNotificationsSettingsContent = document.getElementById(
    'telegram-notifications-settings-content',
  );
  const loadingBars = document.createElement('span');
  loadingBars.classList.add('loading', 'loading-bars', 'loading-lg', 'mx-auto');

  deleteProfileBtn.addEventListener('click', async () => {
    const confirmed = await confirmDialog({
      title: 'Delete your account?',
      message:
        'This permanently deletes your profile, your shows and your notification settings. It cannot be undone.',
      confirmLabel: 'Delete account',
      danger: true,
    });
    if (!confirmed) {
      return;
    }
    const result = await deleteProfile();
    if (result.error) {
      notification(result.messages, 'alert-error');
      return;
    }
    notification(result.messages, 'alert-info');
    window.location.href = '/register';
  });

  if (resendEmailBtn) {
    resendEmailBtn.addEventListener('click', async () => {
      const response = await resendEmail();
      if (response.error) {
        notification(response.messages, 'alert-error');
        return;
      }
      notification(response.messages, 'alert-success');
    });
  }

  initCalendarGenreFilters();
  initCalendarNetworkFilters();
  initCalendarCountryFilters();

  weekStartCheckbox?.addEventListener('change', async ({ target }) => {
    const t = target as HTMLInputElement;
    t.disabled = true;
    const response = await setStartOfWeekSunday(t.checked);
    if (response.error) {
      t.disabled = false;
      notification(response.messages, 'alert-error');
      return;
    }
    t.disabled = false;
    notification(response.messages, 'alert-success');
  });

  const updateCalendarWeightLevels = async () => {
    if (!popularWeightLevelSelect || !premieresWeightLevelSelect) {
      return;
    }
    const previousPopular = popularWeightLevelSelect.value;
    const previousPremieres = premieresWeightLevelSelect.value;
    popularWeightLevelSelect.disabled = true;
    premieresWeightLevelSelect.disabled = true;
    const response = await setCalendarWeightLevels(
      popularWeightLevelSelect.value,
      premieresWeightLevelSelect.value,
    );
    if (response.error) {
      popularWeightLevelSelect.value = previousPopular;
      premieresWeightLevelSelect.value = previousPremieres;
      popularWeightLevelSelect.disabled = false;
      premieresWeightLevelSelect.disabled = false;
      notification(response.messages.flat(), 'alert-error');
      return;
    }
    popularWeightLevelSelect.disabled = false;
    premieresWeightLevelSelect.disabled = false;
    notification(response.messages, 'alert-success');
  };

  popularWeightLevelSelect?.addEventListener(
    'change',
    updateCalendarWeightLevels,
  );
  premieresWeightLevelSelect?.addEventListener(
    'change',
    updateCalendarWeightLevels,
  );

  hoverDetailsCheckbox?.addEventListener(
    'change',
    async ({ target }) => {
      const t = target as HTMLInputElement;
      t.disabled = true;
      const response = await setShowHoverDetails(t.checked);
      if (response.error) {
        t.checked = !t.checked;
        t.disabled = false;
        notification(response.messages.flat(), 'alert-error');
        return;
      }
      t.disabled = false;
      notification(response.messages, 'alert-success');
    },
  );

  icsFeedCopyBtn?.addEventListener('click', async () => {
    if (!icsFeedUrlInput) {
      return;
    }
    try {
      await navigator.clipboard.writeText(icsFeedUrlInput.value);
      notification(['link copied'], 'alert-success');
    } catch {
      icsFeedUrlInput.select();
      notification(['select the link and copy it manually'], 'alert-error');
    }
  });

  icsFeedGenerateBtn?.addEventListener('click', async ({ target }) => {
    const t = target as HTMLButtonElement;
    t.disabled = true;
    const response = await setIcsFeedAction('generate');
    if (response.error) {
      t.disabled = false;
      notification(response.messages.flat(), 'alert-error');
      return;
    }
    notification(response.messages, 'alert-success');
    await new Promise(resolve => setTimeout(resolve, 250));
    window.location.reload();
  });

  icsFeedResetBtn?.addEventListener('click', async ({ target }) => {
    const t = target as HTMLButtonElement;
    const confirmed = await confirmDialog({
      title: 'Reset calendar feed link?',
      message:
        'Your current calendar feed link will stop working immediately. You will need to add the new link to your calendar app.',
      confirmLabel: 'Reset link',
      danger: true,
    });
    if (!confirmed) {
      return;
    }
    t.disabled = true;
    const response = await setIcsFeedAction('regenerate');
    if (response.error) {
      t.disabled = false;
      notification(response.messages.flat(), 'alert-error');
      return;
    }
    notification(response.messages, 'alert-success');
    await new Promise(resolve => setTimeout(resolve, 250));
    window.location.reload();
  });

  icsFeedDisableBtn?.addEventListener('click', async ({ target }) => {
    const t = target as HTMLButtonElement;
    const confirmed = await confirmDialog({
      title: 'Disable calendar feed?',
      message: 'Your calendar app will stop receiving episodes from the feed.',
      confirmLabel: 'Disable feed',
      danger: true,
    });
    if (!confirmed) {
      return;
    }
    t.disabled = true;
    const response = await setIcsFeedAction('disable');
    if (response.error) {
      t.disabled = false;
      notification(response.messages.flat(), 'alert-error');
      return;
    }
    notification(response.messages, 'alert-success');
    await new Promise(resolve => setTimeout(resolve, 250));
    window.location.reload();
  });

  icsNotificationsOnlyToggle?.addEventListener(
    'change',
    async ({ target }) => {
      const t = target as HTMLInputElement;
      t.disabled = true;
      const response = await setIcsNotificationsOnly(t.checked);
      if (response.error) {
        t.checked = !t.checked;
        t.disabled = false;
        notification(response.messages.flat(), 'alert-error');
        return;
      }
      t.disabled = false;
      notification(response.messages, 'alert-success');
    },
  );

  notificationTimeSelect?.addEventListener('change', async ({ target }) => {
    const t = target as HTMLInputElement;
    t.disabled = true;
    const response = await setNotificationTime(t.value);
    if (response.error) {
      t.disabled = false;
      notification(response.messages, 'alert-error');
      return;
    }
    t.disabled = false;
    notification(response.messages, 'alert-success');
  });

  ntfyNotificationsToggle?.addEventListener('change', async ({ target }) => {
    const t = target as HTMLInputElement;

    const ntfyEnabled = t.dataset.ntfyEnabled;
    if (ntfyEnabled === undefined) {
      return;
    }
    if (ntfyEnabled === 'false') {
      t.checked
        ? ntfyNotificationsSettingsContent?.classList.remove('hidden')
        : ntfyNotificationsSettingsContent?.classList.add('hidden');
    }

    if (ntfyEnabled === 'true') {
      t.disabled = true;
      const confirmed = await confirmDialog({
        title: 'Disable ntfy notifications?',
        message:
          'This deletes the current topic ID and notification credentials.',
        confirmLabel: 'Disable ntfy',
        danger: true,
      });
      if (!confirmed) {
        t.disabled = false;
        t.checked = true;
        return;
      }

      ntfyNotificationsSettingsContent?.insertAdjacentElement(
        'beforeend',
        loadingBars,
      );
      const response = await disableNtfyNotifications();
      if (response.error) {
        t.checked = true;
        t.disabled = false;
        ntfyNotificationsSettingsContent?.removeChild(loadingBars);
        notification(response.messages, 'alert-error');
        return;
      }
      ntfyNotificationsSettingsContent?.removeChild(loadingBars);
      notification(response.messages, 'alert-success');
      //sleep to show success message
      new Promise(resolve => setTimeout(resolve, 250));
      //refresh the page
      window.location.reload();
    }
  });

  discordNotificationsToggle?.addEventListener('change', async ({ target }) => {
    const t = target as HTMLInputElement;

    const discordEnabled = t.dataset.discordEnabled;
    if (discordEnabled === undefined) {
      return;
    }
    if (discordEnabled === 'false') {
      t.checked
        ? discordNotificationsSettingsContent?.classList.remove('hidden')
        : discordNotificationsSettingsContent?.classList.add('hidden');
    }

    if (discordEnabled === 'true') {
      t.disabled = true;
      const confirmed = await confirmDialog({
        title: 'Disable Discord notifications?',
        message: 'No more episode notifications will be sent to Discord.',
        confirmLabel: 'Disable Discord',
        danger: true,
      });
      if (!confirmed) {
        t.disabled = false;
        t.checked = true;
        return;
      }

      discordNotificationsSettingsContent?.insertAdjacentElement(
        'beforeend',
        loadingBars,
      );
      const response = await disableDiscordNotifications();
      if (response.error) {
        t.checked = true;
        t.disabled = false;
        discordNotificationsSettingsContent?.removeChild(loadingBars);
        notification(response.messages, 'alert-error');
        return;
      }
      discordNotificationsSettingsContent?.removeChild(loadingBars);
      notification(response.messages, 'alert-success');
      //sleep to show success message
      new Promise(resolve => setTimeout(resolve, 250));
      //refresh the page
      window.location.reload();
    }
  });

  telegramNotificationsToggle?.addEventListener(
    'change',
    async ({ target }) => {
      const t = target as HTMLInputElement;

      const telegramEnabled = t.dataset.telegramEnabled;
      if (telegramEnabled === undefined) {
        return;
      }
      if (telegramEnabled === 'false') {
        t.checked
          ? telegramNotificationsSettingsContent?.classList.remove('hidden')
          : telegramNotificationsSettingsContent?.classList.add('hidden');
      }

      if (telegramEnabled === 'true') {
        t.disabled = true;
        const confirmed = await confirmDialog({
          title: 'Disable Telegram notifications?',
          message:
            'No more episode notifications will be sent to Telegram.',
          confirmLabel: 'Disable Telegram',
          danger: true,
        });
        if (!confirmed) {
          t.disabled = false;
          t.checked = true;
          return;
        }

        telegramNotificationsSettingsContent?.insertAdjacentElement(
          'beforeend',
          loadingBars,
        );
        const response = await disableTelegramNotifications();
        if (response.error) {
          t.checked = true;
          t.disabled = false;
          telegramNotificationsSettingsContent?.removeChild(loadingBars);
          notification(response.messages, 'alert-error');
          return;
        }
        telegramNotificationsSettingsContent?.removeChild(loadingBars);
        notification(response.messages, 'alert-success');
        new Promise(resolve => setTimeout(resolve, 250));
        window.location.reload();
      }
    },
  );

  enableNtfyNotificationsForm?.addEventListener('submit', async e => {
    e.preventDefault();
    assertFormElement(enableNtfyNotificationsForm);
    const formData = new FormData(enableNtfyNotificationsForm);

    const password = formData.get('notificationsPassword');
    const confirmPassword = formData.get('confirmNotificationsPassword');

    if (
      password === null ||
      typeof password !== 'string' ||
      password.trim() === ''
    ) {
      return;
    }
    if (
      confirmPassword === null ||
      typeof confirmPassword !== 'string' ||
      confirmPassword.trim() === ''
    ) {
      return;
    }

    ntfyNotificationsSettingsContent?.insertAdjacentElement(
      'beforeend',
      loadingBars,
    );
    assertButtonElement(ntfySubmitBtn);
    ntfySubmitBtn.disabled = true;

    const response = await enableNtfyNotifications(password, confirmPassword);

    if (response.error) {
      ntfySubmitBtn.disabled = false;
      ntfyNotificationsSettingsContent?.removeChild(loadingBars);
      notification(response.messages.flat(), 'alert-error');
      return;
    }
    ntfyNotificationsSettingsContent?.removeChild(loadingBars);

    notification(response.messages, 'alert-success');
    //sleep to show success message
    new Promise(resolve => setTimeout(resolve, 250));
    //refresh the page
    window.location.reload();
  });

  enableDiscordNotificationsForm?.addEventListener('submit', async e => {
    e.preventDefault();
    assertFormElement(enableDiscordNotificationsForm);
    const formData = new FormData(enableDiscordNotificationsForm);

    const discordWebhookUrl = formData.get('discordWebhookUrl');

    if (
      discordWebhookUrl === null ||
      typeof discordWebhookUrl !== 'string' ||
      discordWebhookUrl.trim() === ''
    ) {
      return;
    }

    discordNotificationsSettingsContent?.insertAdjacentElement(
      'beforeend',
      loadingBars,
    );
    assertButtonElement(discordSubmitBtn);
    discordSubmitBtn.disabled = true;

    const response = await enableDiscordNotifications(discordWebhookUrl);

    if (response.error) {
      discordSubmitBtn.disabled = false;
      discordNotificationsSettingsContent?.removeChild(loadingBars);
      notification(response.messages.flat(), 'alert-error');
      return;
    }
    discordNotificationsSettingsContent?.removeChild(loadingBars);

    notification(response.messages, 'alert-success');
    //sleep to show success message
    new Promise(resolve => setTimeout(resolve, 250));
    //refresh the page
    window.location.reload();
  });

  enableTelegramNotificationsForm?.addEventListener('submit', async e => {
    e.preventDefault();
    assertFormElement(enableTelegramNotificationsForm);
    const formData = new FormData(enableTelegramNotificationsForm);

    const telegramChatId = formData.get('telegramChatId');

    if (
      telegramChatId === null ||
      typeof telegramChatId !== 'string' ||
      telegramChatId.trim() === ''
    ) {
      return;
    }

    telegramNotificationsSettingsContent?.insertAdjacentElement(
      'beforeend',
      loadingBars,
    );
    assertButtonElement(telegramSubmitBtn);
    telegramSubmitBtn.disabled = true;

    const response = await enableTelegramNotifications(telegramChatId.trim());

    if (response.error) {
      telegramSubmitBtn.disabled = false;
      telegramNotificationsSettingsContent?.removeChild(loadingBars);
      notification(response.messages.flat(), 'alert-error');
      return;
    }
    telegramNotificationsSettingsContent?.removeChild(loadingBars);

    notification(response.messages, 'alert-success');
    new Promise(resolve => setTimeout(resolve, 250));
    window.location.reload();
  });

  testNtfyBtn?.addEventListener('click', async function ({ target }) {
    const t = target as HTMLButtonElement;
    t.disabled = true;
    const response = await sendTestNtfy();
    if (response.error) {
      t.disabled = false;
      notification(response.messages, 'alert-error');
      return;
    }
    t.disabled = false;
    notification(response.messages, 'alert-success');
  });

  testDiscordBtn?.addEventListener('click', async function ({ target }) {
    const t = target as HTMLButtonElement;
    t.disabled = true;
    const response = await sendTestDiscord();
    if (response.error) {
      t.disabled = false;
      notification(response.messages, 'alert-error');
      return;
    }
    t.disabled = false;
    notification(response.messages, 'alert-success');
  });

  testTelegramBtn?.addEventListener('click', async function ({ target }) {
    const t = target as HTMLButtonElement;
    t.disabled = true;
    const response = await sendTestTelegram();
    if (response.error) {
      t.disabled = false;
      notification(response.messages, 'alert-error');
      return;
    }
    t.disabled = false;
    notification(response.messages, 'alert-success');
  });

  signOutEverywhereBtn?.addEventListener('click', async function ({ target }) {
    const t = target as HTMLButtonElement;
    const confirmed = await confirmDialog({
      title: 'Log out of all other devices?',
      message:
        'Every other browser will have to log in again. This device stays signed in.',
      confirmLabel: 'Log out other devices',
      danger: true,
    });
    if (!confirmed) {
      return;
    }
    t.disabled = true;
    const response = await logoutEverywhere();
    t.disabled = false;
    if (response.error) {
      notification(response.messages, 'alert-error');
      return;
    }
    notification(response.messages, 'alert-success');
  });
});
