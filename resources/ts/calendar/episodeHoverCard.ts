import { Episode } from '../types';

const HOVER_DELAY = 150;

let enabled = false;
let card: HTMLDivElement | null = null;
let activeTimer: number | undefined;

function ensureCard(): HTMLDivElement {
  if (card) {
    return card;
  }

  card = document.createElement('div');
  card.id = 'episode-hover-card';
  card.setAttribute('role', 'tooltip');
  card.className =
    'pointer-events-none fixed z-[70] hidden w-80 max-w-[calc(100vw-1rem)] rounded-xl border border-base-content/20 bg-base-100 p-3 text-xs text-base-content shadow-lg';
  document.body.append(card);
  return card;
}

function createElement<K extends keyof HTMLElementTagNameMap>(
  tag: K,
  className: string,
  text?: string,
): HTMLElementTagNameMap[K] {
  const element = document.createElement(tag);
  element.className = className;
  if (text) {
    element.textContent = text;
  }
  return element;
}

function renderCard(episode: Episode): void {
  const hoverCard = ensureCard();
  hoverCard.replaceChildren();

  hoverCard.append(
    createElement(
      'div',
      'text-sm font-semibold leading-tight',
      episode.showName,
    ),
  );

  const code =
    episode.seasonNumber && episode.episodeNumber
      ? `S${episode.seasonNumber} E${episode.episodeNumber}`
      : episode.type.includes('special')
        ? 'Special'
        : '';
  const episodeLine = [episode.episodeName, code].filter(Boolean).join(' · ');
  if (episodeLine) {
    hoverCard.append(
      createElement(
        'div',
        'mt-0.5 text-xs text-base-content/70',
        episodeLine,
      ),
    );
  }

  const metaParts: string[] = [];
  const isStreamingOnly = !episode.networkName && Boolean(episode.webChannelName);
  if (episode.airstamp && !isStreamingOnly) {
    const airtime = new Date(episode.airstamp).toLocaleString(
      navigator.language,
      {
        weekday: 'short',
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: 'numeric',
      },
    );
    metaParts.push(airtime);
  }
  if (episode.networkName) {
    metaParts.push(episode.networkName);
  }
  if (
    episode.webChannelName &&
    episode.webChannelName !== episode.networkName
  ) {
    metaParts.push(episode.webChannelName);
  }
  if (episode.runtime) {
    metaParts.push(`Runtime: ${episode.runtime} min`);
  }

  if (metaParts.length > 0) {
    const meta = createElement(
      'div',
      'mt-2 flex flex-wrap gap-x-2 gap-y-0.5 text-[11px] text-base-content/70',
    );
    metaParts.forEach(part => {
      meta.append(createElement('span', '', part));
    });
    hoverCard.append(meta);
  }

  if (episode.episodeSummary) {
    hoverCard.append(
      createElement(
        'p',
        'mt-2 line-clamp-4 leading-snug text-base-content/90',
        episode.episodeSummary,
      ),
    );
  }

  if (episode.showSummary) {
    const showSection = createElement(
      'div',
      'mt-2 border-t border-base-content/10 pt-2',
    );
    showSection.append(
      createElement(
        'div',
        'text-[11px] font-semibold uppercase tracking-wide text-base-content/60',
        'About the show',
      ),
      createElement(
        'p',
        'mt-0.5 leading-snug text-base-content/80',
        episode.showSummary,
      ),
    );
    hoverCard.append(showSection);
  }
}

function positionCard(anchor: HTMLElement, hoverCard: HTMLDivElement): void {
  const rect = anchor.getBoundingClientRect();
  const cardRect = hoverCard.getBoundingClientRect();
  const margin = 8;
  const gap = 6;

  let left = rect.left + rect.width / 2 - cardRect.width / 2;
  left = Math.max(
    margin,
    Math.min(left, window.innerWidth - cardRect.width - margin),
  );

  let top = rect.bottom + gap;
  if (top + cardRect.height > window.innerHeight - margin) {
    top = rect.top - cardRect.height - gap;
  }
  if (top < margin) {
    top = margin;
  }

  hoverCard.style.left = `${Math.round(left)}px`;
  hoverCard.style.top = `${Math.round(top)}px`;
}

function showCard(anchor: HTMLElement, episode: Episode): void {
  if (!enabled || !anchor.isConnected) {
    return;
  }

  const hoverCard = ensureCard();
  renderCard(episode);
  hoverCard.classList.remove('hidden');
  positionCard(anchor, hoverCard);
}

function hideEpisodeHoverCard(): void {
  window.clearTimeout(activeTimer);
  activeTimer = undefined;
  card?.classList.add('hidden');
}

function setupEpisodeHoverCard(): void {
  ensureCard();

  window.addEventListener('scroll', hideEpisodeHoverCard, true);
  window.addEventListener('resize', hideEpisodeHoverCard);
  document.addEventListener('pointerdown', hideEpisodeHoverCard);
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape') {
      hideEpisodeHoverCard();
    }
  });
}

function setEpisodeHoverEnabled(value: boolean): void {
  enabled = value;
  if (!enabled) {
    hideEpisodeHoverCard();
  }
}

function bindEpisodeHover(anchor: HTMLElement, episode: Episode): void {
  anchor.addEventListener('pointerenter', () => {
    if (
      !enabled ||
      !window.matchMedia('(hover: hover)').matches
    ) {
      return;
    }
    window.clearTimeout(activeTimer);
    activeTimer = window.setTimeout(() => {
      showCard(anchor, episode);
    }, HOVER_DELAY);
  });

  anchor.addEventListener('pointerleave', hideEpisodeHoverCard);

  anchor.addEventListener('focus', () => {
    if (!enabled || !window.matchMedia('(hover: hover)').matches) {
      return;
    }
    window.clearTimeout(activeTimer);
    showCard(anchor, episode);
  });

  anchor.addEventListener('blur', hideEpisodeHoverCard);
  anchor.addEventListener('click', hideEpisodeHoverCard);
}

export {
  bindEpisodeHover,
  hideEpisodeHoverCard,
  setEpisodeHoverEnabled,
  setupEpisodeHoverCard,
};
