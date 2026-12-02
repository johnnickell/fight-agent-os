import { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react';

import { matchApplicationRoute } from '@/routes/applicationRoutes';

export type ApplicationNavigation = (target: string, replace?: boolean, invalid?: boolean) => void;

type FocusDestination = (pathname: string) => void;

/** Complete a keyboard focus request only when the destination has committed */
export function DestinationHeadingFocus({
  pathname,
  focusDestination
}: {
  pathname: string;
  focusDestination?: FocusDestination | undefined;
}) {
  useLayoutEffect(() => focusDestination?.(pathname), [pathname, focusDestination]);
  return null;
}

/** Native links remain usable; same-document navigation preserves the one volatile session owner */
export function useApplicationNavigation(initialPathname: string) {
  const [pathname, setPathname] = useState(initialPathname);
  const [tableRestoration, restoreTable] = useState<Readonly<{ invalid: boolean }>>();
  const headingRequest = useRef<{ pathname: string; origin: HTMLElement } | null>(null);
  const focusDestination = useCallback((destination: string) => {
    const request = headingRequest.current;
    if (request?.pathname !== destination) return;
    headingRequest.current = null;
    if (document.activeElement !== document.body && document.activeElement !== request.origin)
      return;
    const heading = document.querySelector<HTMLElement>('#main-content h1');
    if (!heading) return;
    if (!heading.hasAttribute('tabindex')) heading.tabIndex = -1;
    heading.focus();
  }, []);
  const navigateTo = useCallback(
    (target: string, replace = false, invalid = false, keyboardOrigin?: HTMLElement) => {
      const separator = target.indexOf('?');
      const path = separator < 0 ? target : target.slice(0, separator);
      const route = matchApplicationRoute(path);
      if (!route || target.includes('#')) return;
      const samePath = window.location.pathname === path;
      if (route.normalizeSearch && samePath && separator < 0) return;
      let address = path;
      if (separator >= 0) {
        if (!route.normalizeSearch) return;
        const normalized = route.normalizeSearch(target.slice(separator));
        address += `?${normalized.search}`;
        const notice = invalid || normalized.invalid;
        if (samePath && address === window.location.pathname + window.location.search) {
          if (notice) restoreTable({ invalid: true });
          return;
        }
        restoreTable({ invalid: notice });
      } else restoreTable(undefined);
      if (!samePath)
        headingRequest.current = keyboardOrigin ? { pathname: path, origin: keyboardOrigin } : null;
      if (replace) window.history.replaceState(null, '', address);
      else window.history.pushState(null, '', address);
      setPathname(path);
    },
    []
  );
  const navigate: ApplicationNavigation = navigateTo;
  useEffect(() => {
    const pop = () => {
      headingRequest.current = null;
      restoreTable(undefined);
      setPathname(window.location.pathname);
    };
    const click = (event: MouseEvent) => {
      if (
        event.defaultPrevented ||
        event.button !== 0 ||
        event.ctrlKey ||
        event.metaKey ||
        event.shiftKey ||
        event.altKey
      )
        return;
      // Embedded controls (including Swagger operation summaries) may contain href-less anchors.
      // Only real native links belong to application navigation.
      const anchor = event.target instanceof Element ? event.target.closest('a[href]') : null;
      if (
        !(anchor instanceof HTMLAnchorElement) ||
        anchor.hasAttribute('data-reload-application') ||
        anchor.hasAttribute('download') ||
        anchor.target ||
        anchor.getAttribute('href')?.startsWith('#')
      )
        return;
      const target = new URL(anchor.href, window.location.origin);
      const route = matchApplicationRoute(target.pathname);
      if (
        target.origin !== window.location.origin ||
        target.hash ||
        !route ||
        (target.search && !route.normalizeSearch)
      )
        return;
      event.preventDefault();
      const keyboardOrigin = event.detail === 0 ? anchor : undefined;
      navigateTo(target.pathname + target.search, false, false, keyboardOrigin);
    };
    window.addEventListener('popstate', pop);
    document.addEventListener('click', click);
    return () => {
      window.removeEventListener('popstate', pop);
      document.removeEventListener('click', click);
    };
  }, [navigateTo]);
  return { pathname, navigate, tableRestoration, focusDestination };
}
