# Changelog (Nouveautés)

What each deploy changed, from inside the app. Reached from the discreet « Nouveautés » link at the bottom of Paramètres (`/settings/changelog`), never from the sidebar. It is not workspace data: every signed-in user sees the same page.

Source: the GitHub releases of `mossyleaf-studio/mossytrunk` (public). Each deploy publishes one release per `v*` tag, its body generated in the Angular conventional-changelog style: `### Features`, `### Bug Fixes`… with items `- **scope:** Subject (#PR)` (scope optional).

## Rules

| # | Rule | Where | Tests |
|---|---|---|---|
| C1 | The server reads the 30 latest releases (`GET api.github.com/repos/mossyleaf-studio/mossytrunk/releases?per_page=30`, no token, a `User-Agent` and an `Accept` header) and keeps the answer one hour in the `app` cache, so GitHub's unauthenticated rate limit is never reached; a failed read is not cached | `PublishedReleases`, `GithubReleases` | `GithubReleasesTest` |
| C2 | GitHub unreachable, an error status or an unreadable body: the page says the changelog is unavailable (translated), never a 500, never GitHub's message | `GithubReleases`, `ListChangelogHandler` | `GithubReleasesTest`, `ChangelogApiTest`, e2e `settings.spec.js` |
| C3 | A release's notes are parsed into sections of items (scope, subject, pull request number); a line the parser does not know is kept as a plain item. The page renders text only (no HTML from the notes) and builds each pull request link from its number on `github.com/mossyleaf-studio/mossytrunk/pull/N` | `ReleaseNotesParser`, `ChangelogPage.vue` | `ReleaseNotesParserTest`, `useChangelog.test.ts` |
| C4 | Newest release first, each with its tag and its date in the user's language; only the newest release is open, and inside a release only Features, Bug Fixes and Performance Improvements, the other sections stay closed. Notes stay in English, the page's own texts are translated | `ChangelogPage.vue` | e2e `settings.spec.js` |

Endpoints: `GET /api/changelog` → `{available, releases: [{tag, publishedAt, sections: [{title, items: [{scope, subject, pullRequest}]}]}]}`. In tests the port is bound to `FakeGithubReleases` (fixture `tests/Fixtures/github/releases.json`).
