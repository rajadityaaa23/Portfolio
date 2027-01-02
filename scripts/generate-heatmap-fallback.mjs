import fs from 'node:fs';
import path from 'node:path';
import { pathToFileURL } from 'node:url';

const UA = 'Mozilla/5.0 (compatible; AdityaPortfolioSync/1.0)';
const HANDLES = {
  github: 'rajadityaaa23',
  leetcode: 'rajadityaaa23',
  codeforces: 'rajadityaaa23',
  codechef: 'rajadityaaa23',
  hackerrank: 'rajadityaaa23',
};

const PROFILE_URLS = {
  github: `https://github.com/${HANDLES.github}`,
  leetcode: `https://leetcode.com/u/${HANDLES.leetcode}/`,
  codeforces: `https://codeforces.com/profile/${HANDLES.codeforces}`,
  codechef: `https://www.codechef.com/users/${HANDLES.codechef}`,
  hackerrank: `https://www.hackerrank.com/profile/${HANDLES.hackerrank}`,
};

const CURATED_REPO_EXCLUDES = new Set([
  'galaxy-green',
  'aiccm',
  'india-weather-app',
  'hospital-pharmacy-stock-system',
  'atm-program',
  'area-calculator',
  'portfolio',
  'rajadityaaa23',
]);

export function normalizeIsoDate(raw) {
  const m = String(raw || '').trim().match(/^(\d{4})-(\d{1,2})-(\d{1,2})$/);
  if (!m) return null;
  return `${m[1]}-${m[2].padStart(2, '0')}-${m[3].padStart(2, '0')}`;
}

export function epochToUtcDate(sec) {
  return new Date(Number(sec) * 1000).toISOString().slice(0, 10);
}

export function epochToIstDate(sec) {
  return new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Kolkata',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).format(new Date(Number(sec) * 1000));
}

export async function fetchGitHubContributions(handle, token = process.env.GH_CONTRIB_TOKEN || '') {
  if (token) {
    const toDt = new Date();
    const fromDt = new Date(toDt.getTime() - 364 * 86400000);
    const query = `query($login:String!,$from:DateTime!,$to:DateTime!){
      viewer { login }
      user(login:$login){
        contributionsCollection(from:$from,to:$to){
          contributionCalendar{ weeks{ contributionDays{ date contributionCount } } }
        }
      }
    }`;
    const res = await fetch('https://api.github.com/graphql', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Authorization: `Bearer ${token.trim()}`, 'User-Agent': UA },
      body: JSON.stringify({ query, variables: { login: handle, from: fromDt.toISOString(), to: toDt.toISOString() } }),
    }).catch(() => null);
    if (res && res.ok) {
      const json = await res.json();
      const weeks = json?.data?.user?.contributionsCollection?.contributionCalendar?.weeks;
      if (Array.isArray(weeks)) {
        const days = {};
        let windowStart = null, windowEnd = null;
        for (const w of weeks) {
          for (const c of (w.contributionDays || [])) {
            const d = normalizeIsoDate(c.date);
            if (!d) continue;
            if (!windowStart || d < windowStart) windowStart = d;
            if (!windowEnd || d > windowEnd) windowEnd = d;
            if (Number(c.contributionCount) > 0) days[d] = Number(c.contributionCount);
          }
        }
        const viewerLogin = (json?.data?.viewer?.login || '').toLowerCase();
        return {
          ok: true,
          days,
          windowStart,
          windowEnd,
          source: viewerLogin === handle.toLowerCase() ? 'graphql-private+public' : 'graphql-public',
        };
      }
    }
  }

  const res = await fetch(`https://github.com/users/${encodeURIComponent(handle)}/contributions`, {
    headers: { 'User-Agent': UA },
  });
  if (!res.ok) throw new Error(`GitHub contributions HTTP ${res.status}`);
  const html = await res.text();
  const idToDate = new Map();
  let windowStart = null, windowEnd = null;
  for (const m of html.matchAll(/<td\b[^>]*>/g)) {
    const tag = m[0];
    const dm = tag.match(/data-date="(\d{4}-\d{2}-\d{2})"/);
    const im = tag.match(/id="([^"]+)"/);
    if (dm && im) {
      idToDate.set(im[1], dm[1]);
      if (!windowStart || dm[1] < windowStart) windowStart = dm[1];
      if (!windowEnd || dm[1] > windowEnd) windowEnd = dm[1];
    }
  }
  const days = {};
  for (const m of html.matchAll(/<tool-tip\b[^>]*for="([^"]+)"[^>]*>([^<]+)<\/tool-tip>/g)) {
    const date = idToDate.get(m[1]);
    if (!date) continue;
    const cm = m[2].trim().match(/^(\d+)\s+contribution/);
    if (cm) {
      const count = Number(cm[1]);
      if (count > 0) days[date] = count;
    }
  }
  return { ok: true, days, windowStart, windowEnd, source: 'public-contributions' };
}

function decodeHtmlEntities(str) {
  return String(str || '')
    .replace(/&amp;/g, '&')
    .replace(/&lt;/g, '<')
    .replace(/&gt;/g, '>')
    .replace(/&quot;/g, '"')
    .replace(/&#39;|&#x27;/g, "'")
    .replace(/&#(\d+);/g, (_, code) => String.fromCharCode(Number(code)))
    .replace(/&#x([0-9a-fA-F]+);/g, (_, hex) => String.fromCharCode(parseInt(hex, 16)));
}

function formatRepoTitle(name) {
  return String(name || '')
    .replace(/[-_]+/g, ' ')
    .replace(/\b\w/g, c => c.toUpperCase());
}

export async function fetchGitHubPortfolioProjects(handle, token = process.env.GH_CONTRIB_TOKEN || '') {
  const cleanToken = String(token || '').trim();
  const handleLower = String(handle || '').toLowerCase();

  // Primary (when token is set): GitHub GraphQL pinnedItems (up to 6 repos, preserving order).
  if (cleanToken) {
    const query = `query($login:String!){
      user(login:$login){
        pinnedItems(first: 6, types: REPOSITORY){
          nodes{
            ... on Repository {
              name
              nameWithOwner
              description
              url
              homepageUrl
              primaryLanguage { name }
              stargazerCount
              pushedAt
              isPrivate
              isArchived
              repositoryTopics(first: 10) {
                nodes { topic { name } }
              }
            }
          }
        }
      }
    }`;
    const gqlRes = await fetch('https://api.github.com/graphql', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Authorization: `Bearer ${cleanToken}`,
        'User-Agent': UA,
      },
      body: JSON.stringify({ query, variables: { login: handle } }),
    }).catch(() => null);

    if (gqlRes && gqlRes.ok) {
      const json = await gqlRes.json().catch(() => null);
      const nodes = json?.data?.user?.pinnedItems?.nodes;
      if (Array.isArray(nodes)) {
        const projects = [];
        for (const node of nodes) {
          if (!node || node.isPrivate || node.isArchived) continue;
          const name = String(node.name || '').trim();
          if (!name) continue;
          const language = String(node.primaryLanguage?.name || '').trim();
          const topics = Array.isArray(node.repositoryTopics?.nodes)
            ? node.repositoryTopics.nodes
                .map(t => String(t?.topic?.name || '').trim().toLowerCase())
                .filter(Boolean)
            : [];
          projects.push({
            repoName: name,
            fullName: node.nameWithOwner || `${handle}/${name}`,
            title: formatRepoTitle(name),
            description:
              (node.description || '').trim() ||
              `Public GitHub repository built with ${language || 'modern web & systems tooling'}.`,
            htmlUrl: node.url || `https://github.com/${handle}/${name}`,
            homepageUrl: String(node.homepageUrl || '').trim(),
            language,
            topics,
            stars: Number(node.stargazerCount) || 0,
            pushedAt: node.pushedAt || new Date().toISOString(),
          });
          if (projects.length >= 6) break;
        }
        return projects;
      }
    }
  }

  // Tokenless fallback: scrape pinned repositories from the public GitHub profile HTML
  // and enrich each via the REST API (falling back to parsed HTML fields on rate limit).
  const profileRes = await fetch(`https://github.com/${encodeURIComponent(handle)}`, {
    headers: { 'User-Agent': UA },
  });
  if (!profileRes.ok) throw new Error(`GitHub profile HTTP ${profileRes.status}`);
  const html = await profileRes.text();

  const seen = new Set();
  const pinnedItems = [];
  for (const m of html.matchAll(/<li[^>]*class="[^"]*pinned-item-list-item[^"]*"[^>]*>([\s\S]*?)<\/li>/g)) {
    const block = m[1];
    const hrefMatch = block.match(/href="\/([^"\/]+\/[^"\/?#]+)"/);
    if (!hrefMatch) continue;
    const slug = hrefMatch[1];
    const [owner, repo] = slug.split('/');
    if (!owner || !repo) continue;
    if (owner.toLowerCase() !== handleLower) continue;
    const key = repo.toLowerCase();
    if (seen.has(key)) continue;
    seen.add(key);

    const descMatch = block.match(/<p[^>]*class="[^"]*pinned-item-desc[^"]*"[^>]*>([\s\S]*?)<\/p>/);
    const langMatch = block.match(/itemprop="programmingLanguage"[^>]*>([^<]+)<\/span>/);
    const starsMatch = block.match(/href="\/[^"]+\/stargazers"[^>]*>[\s\S]*?(\d[\d,]*)\s*<\/a>/);
    pinnedItems.push({
      owner,
      repo,
      fallbackDescription: descMatch
        ? decodeHtmlEntities(descMatch[1].replace(/<[^>]+>/g, '').replace(/\s+/g, ' ').trim())
        : '',
      fallbackLanguage: langMatch ? decodeHtmlEntities(langMatch[1].trim()) : '',
      fallbackStars: starsMatch ? Number(starsMatch[1].replace(/,/g, '')) || 0 : 0,
    });
    if (pinnedItems.length >= 6) break;
  }

  const projects = [];
  for (const item of pinnedItems) {
    const restRes = await fetch(
      `https://api.github.com/repos/${encodeURIComponent(handle)}/${encodeURIComponent(item.repo)}`,
      { headers: { Accept: 'application/vnd.github+json', 'User-Agent': UA } },
    ).catch(() => null);

    if (restRes && restRes.ok) {
      const r = await restRes.json().catch(() => null);
      if (r && !r.private && !r.archived) {
        const name = String(r.name || item.repo).trim();
        const language = String(r.language || item.fallbackLanguage || '').trim();
        const topics = Array.isArray(r.topics)
          ? r.topics.map(t => String(t).trim().toLowerCase()).filter(Boolean)
          : [];
        projects.push({
          repoName: name,
          fullName: r.full_name || `${handle}/${name}`,
          title: formatRepoTitle(name),
          description:
            (r.description || '').trim() ||
            item.fallbackDescription ||
            `Public GitHub repository built with ${language || 'modern web & systems tooling'}.`,
          htmlUrl: r.html_url || `https://github.com/${handle}/${name}`,
          homepageUrl: String(r.homepage || '').trim(),
          language,
          topics,
          stars: Number(r.stargazers_count) || item.fallbackStars || 0,
          pushedAt: r.pushed_at || new Date().toISOString(),
        });
        continue;
      }
      if (r && (r.private || r.archived)) continue;
    }

    // Graceful fallback when REST enrichment fails or is rate-limited.
    const language = item.fallbackLanguage || '';
    projects.push({
      repoName: item.repo,
      fullName: `${handle}/${item.repo}`,
      title: formatRepoTitle(item.repo),
      description:
        item.fallbackDescription ||
        `Public GitHub repository built with ${language || 'modern web & systems tooling'}.`,
      htmlUrl: `https://github.com/${handle}/${item.repo}`,
      homepageUrl: '',
      language,
      topics: [],
      stars: item.fallbackStars || 0,
      pushedAt: new Date().toISOString(),
    });
  }

  return projects;
}

export const fetchGitHubPinnedProjects = fetchGitHubPortfolioProjects;

export async function fetchLeetCode(handle) {
  const query = `query userCalendar($username: String!, $year: Int) {
    matchedUser(username: $username) {
      userCalendar(year: $year) {
        activeYears
        streak
        totalActiveDays
        submissionCalendar
      }
    }
  }`;
  const run = async (year) => {
    const res = await fetch('https://leetcode.com/graphql', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Referer': 'https://leetcode.com',
        'User-Agent': UA,
      },
      body: JSON.stringify({ query, variables: year ? { username: handle, year } : { username: handle } }),
    });
    if (!res.ok) throw new Error(`LeetCode GraphQL HTTP ${res.status}`);
    return res.json();
  };

  const base = await run(null);
  const cal = base?.data?.matchedUser?.userCalendar;
  if (!cal) throw new Error('LeetCode userCalendar missing');
  const days = {};
  const mergeCal = (jsonStr) => {
    const parsed = JSON.parse(jsonStr || '{}');
    for (const [ts, count] of Object.entries(parsed)) {
      const date = epochToUtcDate(ts);
      const n = Number(count) || 0;
      if (n > 0) days[date] = Math.max(days[date] || 0, n);
    }
  };
  mergeCal(cal.submissionCalendar);
  const currentYear = new Date().getUTCFullYear();
  for (const yr of (cal.activeYears || [])) {
    if (Number(yr) !== currentYear) {
      const yrData = await run(Number(yr)).catch(() => null);
      mergeCal(yrData?.data?.matchedUser?.userCalendar?.submissionCalendar);
    }
  }
  return {
    ok: true,
    days,
    windowStart: new Date(Date.now() - 365 * 86400000).toISOString().slice(0, 10),
    windowEnd: new Date().toISOString().slice(0, 10),
    source: 'graphql',
    remoteStreak: Number(cal.streak) || 0,
    remoteActiveDays: Number(cal.totalActiveDays) || Object.keys(days).length,
  };
}

export async function fetchCodeforces(handle) {
  const days = {};
  let from = 1;
  const batchSize = 10000;
  for (let page = 0; page < 20; page++) {
    const res = await fetch(`https://codeforces.com/api/user.status?handle=${encodeURIComponent(handle)}&from=${from}&count=${batchSize}`, {
      headers: { 'User-Agent': UA },
    });
    if (!res.ok) {
      if (page === 0) throw new Error(`Codeforces API HTTP ${res.status}`);
      break;
    }
    const data = await res.json();
    if (data.status !== 'OK' || !Array.isArray(data.result)) {
      if (page === 0) throw new Error(`Codeforces status: ${data.comment || data.status}`);
      break;
    }
    for (const sub of data.result) {
      if (!sub || typeof sub.creationTimeSeconds !== 'number') continue;
      const date = epochToIstDate(sub.creationTimeSeconds);
      days[date] = (days[date] || 0) + 1;
    }
    if (data.result.length < batchSize) break;
    from += batchSize;
  }
  return {
    ok: true,
    days,
    windowStart: new Date(Date.now() - 7 * 86400000).toISOString().slice(0, 10),
    windowEnd: new Date().toISOString().slice(0, 10),
    source: 'rest-api',
  };
}

export async function fetchCodeChef(handle) {
  const res = await fetch(`https://www.codechef.com/users/${encodeURIComponent(handle)}`, {
    headers: { 'User-Agent': UA },
  });
  if (!res.ok) throw new Error(`CodeChef HTTP ${res.status}`);
  const html = await res.text();
  const match = html.match(/var\s+userDailySubmissionsStats\s*=\s*(\[[^;]+\]);/);
  if (!match) throw new Error('CodeChef userDailySubmissionsStats not found');
  const arr = JSON.parse(match[1]);
  const days = {};
  let windowStart = null, windowEnd = null;
  for (const item of arr) {
    const date = normalizeIsoDate(item?.date);
    const val = Number(item?.value) || 0;
    if (!date) continue;
    if (!windowStart || date < windowStart) windowStart = date;
    if (!windowEnd || date > windowEnd) windowEnd = date;
    if (val > 0) days[date] = val;
  }
  return { ok: true, days, windowStart, windowEnd, source: 'profile-stats' };
}

export async function fetchHackerRank(handle) {
  const res = await fetch(`https://www.hackerrank.com/rest/hackers/${encodeURIComponent(handle)}/submission_histories`, {
    headers: { 'User-Agent': UA },
  });
  if (!res.ok) throw new Error(`HackerRank HTTP ${res.status}`);
  const data = await res.json();
  const days = {};
  for (const [rawDate, rawVal] of Object.entries(data || {})) {
    const date = normalizeIsoDate(rawDate);
    const val = Number(rawVal) || 0;
    if (date && val > 0) days[date] = val;
  }
  return {
    ok: true,
    days,
    windowStart: new Date(Date.now() - 7 * 86400000).toISOString().slice(0, 10),
    windowEnd: new Date().toISOString().slice(0, 10),
    source: 'rest-api',
  };
}

export function mergeNonDestructivePlatform(prevPlatform, nextResult, meta, nowIso, recentPruneDays = 7) {
  const rankMap = {
    'graphql-private+public': 30,
    'graphql-public': 20,
    'graphql': 20,
    'rest-api': 20,
    'profile-stats': 15,
    'public-contributions': 10,
    'public': 10,
  };
  const rankOf = t => rankMap[String(t || 'public').toLowerCase()] || 10;

  const prevDays = (prevPlatform && typeof prevPlatform.days === 'object') ? prevPlatform.days : {};
  const prevTier = prevPlatform?.source || 'public';
  const prevRank = rankOf(prevTier);
  const cutoff = new Date(Date.now() - recentPruneDays * 86400000).toISOString().slice(0, 10);

  if (!nextResult || !nextResult.ok) {
    return {
      label: meta.label,
      unit: meta.unit,
      handle: meta.handle,
      url: meta.url,
      ok: false,
      archived: Object.keys(prevDays).length > 0,
      syncedAt: prevPlatform?.syncedAt || nowIso,
      source: prevTier,
      error: nextResult?.error || 'Sync failed',
      days: { ...prevDays },
    };
  }

  const merged = { ...prevDays };
  const newTier = nextResult.source || 'api';
  const newRank = rankOf(newTier);
  const ws = nextResult.windowStart || null;
  const we = nextResult.windowEnd || null;

  if (ws && we && newRank >= prevRank && Object.keys(nextResult.days || {}).length > 0) {
    const pruneStart = ws > cutoff ? ws : cutoff;
    for (const d of Object.keys(merged)) {
      if (d >= pruneStart && d <= we) delete merged[d];
    }
  }

  for (const [d, rawC] of Object.entries(nextResult.days || {})) {
    const cnt = Number(rawC) || 0;
    if (cnt <= 0) continue;
    if (d >= cutoff && newRank >= prevRank) {
      merged[d] = cnt;
    } else {
      merged[d] = Math.max(Number(merged[d]) || 0, cnt);
    }
  }

  const sortedDays = {};
  for (const d of Object.keys(merged).sort()) {
    sortedDays[d] = merged[d];
  }

  return {
    label: meta.label,
    unit: meta.unit,
    handle: meta.handle,
    url: meta.url,
    ok: true,
    archived: Object.keys(sortedDays).length > 0,
    syncedAt: nowIso,
    source: newRank >= prevRank ? newTier : prevTier,
    days: sortedDays,
  };
}

export async function buildLiveSnapshot(prevHeatmap = null, prevProjects = null) {
  const now = new Date().toISOString();
  const metas = {
    github: { label: 'GitHub', unit: 'contributions', handle: HANDLES.github, url: PROFILE_URLS.github },
    leetcode: { label: 'LeetCode', unit: 'submissions', handle: HANDLES.leetcode, url: PROFILE_URLS.leetcode },
    codeforces: { label: 'Codeforces', unit: 'submissions', handle: HANDLES.codeforces, url: PROFILE_URLS.codeforces },
    codechef: { label: 'CodeChef', unit: 'submissions', handle: HANDLES.codechef, url: PROFILE_URLS.codechef },
    hackerrank: { label: 'HackerRank', unit: 'submissions', handle: HANDLES.hackerrank, url: PROFILE_URLS.hackerrank },
  };

  const results = await Promise.allSettled([
    fetchGitHubContributions(HANDLES.github),
    fetchLeetCode(HANDLES.leetcode),
    fetchCodeforces(HANDLES.codeforces),
    fetchCodeChef(HANDLES.codechef),
    fetchHackerRank(HANDLES.hackerrank),
  ]);

  const prevPlatforms = (prevHeatmap && typeof prevHeatmap.platforms === 'object') ? prevHeatmap.platforms : {};
  const keys = ['github', 'leetcode', 'codeforces', 'codechef', 'hackerrank'];
  const platforms = {};
  keys.forEach((key, i) => {
    const r = results[i];
    const nextRes = r.status === 'fulfilled' ? r.value : { ok: false, error: r.reason?.message || 'Fetch error' };
    platforms[key] = mergeNonDestructivePlatform(prevPlatforms[key] || null, nextRes, metas[key], now);
  });

  let projects = Array.isArray(prevProjects?.projects) ? prevProjects.projects : [];
  let projectsOk = false;
  try {
    projects = await fetchGitHubPortfolioProjects(HANDLES.github);
    projectsOk = true;
  } catch {}

  return {
    heatmap: {
      generatedAt: now,
      timezone: 'Asia/Kolkata',
      syncMode: 'baseline-snapshot',
      platforms,
    },
    projects: {
      generatedAt: now,
      syncMode: 'pinned-snapshot',
      filterMode: 'pinned',
      pinnedOnly: true,
      ok: projectsOk,
      projects,
    },
  };
}

const isMain = Boolean(process.argv[1]) && import.meta.url === pathToFileURL(fs.realpathSync(process.argv[1])).href;
if (isMain) {
  const hmOut = path.resolve(process.cwd(), 'public/data/heatmap-fallback.json');
  const prOut = path.resolve(process.cwd(), 'public/data/projects-fallback.json');
  fs.mkdirSync(path.dirname(hmOut), { recursive: true });
  const readJsonSafe = (p) => {
    try { return JSON.parse(fs.readFileSync(p, 'utf8')); } catch { return null; }
  };
  const snap = await buildLiveSnapshot(readJsonSafe(hmOut), readJsonSafe(prOut));
  fs.writeFileSync(hmOut, JSON.stringify(snap.heatmap, null, 2) + '\n', 'utf8');
  fs.writeFileSync(prOut, JSON.stringify(snap.projects, null, 2) + '\n', 'utf8');
  const summary = Object.entries(snap.heatmap.platforms).map(([k, v]) => {
    const sum = Object.values(v.days).reduce((a, b) => a + b, 0);
    return `${k}: ok=${v.ok} days=${Object.keys(v.days).length} total=${sum}`;
  });
  console.log('Wrote', hmOut, '&', prOut);
  console.log(summary.join(' | '), `| pinned_projects=${snap.projects.projects.length}`);
}
