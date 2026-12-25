export interface Result {
  error: boolean;
  messages: string[];
  body?: {
    result: Show[];
    pagination: Pagination;
    episodes: Episode[];
    shows: Show[];
    show?: Show;
  };
}

export interface Show {
  id: number;
  name: string;
  imageMedium: string;
  slug: string;
}

export interface Episode {
  id: number;
  showId: number;
  showName: string;
  showSlug: string;
  episodeName: string;
  seasonNumber: number;
  episodeNumber: number;
  episodeSummary: string;
  showSummary?: string | null;
  type: string;
  airstamp: string;
  image: string;
  networkName: string;
  webChannelName: string;
  runtime: number | null;
}
export interface Pagination {
  page: number;
  totalPages: number;
  showCount: number;
  genre?: string;
  sort?: string;
}

export interface Actor {
  person: {
    name: string;
  };
}

export type ConsentValue = 'accepted' | 'rejected';

export type Schedule = 'user' | 'popular' | 'premieres';

export type notificationType = 'alert-info' | 'alert-error' | 'alert-success';
