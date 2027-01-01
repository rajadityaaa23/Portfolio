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

export async function fetchGitHubPortfolioProjects(handle, token = process.env.GH_CONTRIB_TOKEN || '') {
  const headers = { Accept: 'application/vnd.github+json', 'User-Agent': UA };
  if (token) headers.Authorization = `Bearer ${token.trim()}`;
  const res = await fetch(`https://api.github.com/users/${encodeURIComponent(handle)}/repos?sort=updated&per_page=100`, { headers });
  if (!res.ok) throw new Error(`GitHub repos HTTP ${res.status}`);
  const repos = await res.json();
  const projects = [];
  for (const r of (Array.isArray(repos) ? repos : [])) {
    if (!r || r.private || r.archived) continue;
    const name = String(r.name || '');
    if (!name || CURATED_REPO_EXCLUDES.has(name.toLowerCase())) continue;
    const topics = Array.isArray(r.topics) ? r.topics.map(t => String(t).toLowerCase()) : [];
    if (!topics.includes('portfolio')) continue;
    projects.push({
      repoName: name,
      fullName: r.full_name || `${handle}/${name}`,
      title: name.replace(/[-_]+/g, ' ').replace(/\b\w/g, c => c.toUpperCase()),
      description: r.description || `Public GitHub repository built with ${r.language || 'modern web & systems tooling'}.`,
      htmlUrl: r.html_url || `https://github.com/${handle}/${name}`,
      homepageUrl: (r.homepage || '').trim(),
      language: r.language || '',
      topics,
      stars: Number(r.stargazers_count) || 0,
      pushedAt: r.pushed_at || new Date().toISOString(),
    });
  }
  return projects;
}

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
      syncMode: 'baseline-snapshot',
      topicFilter: 'portfolio',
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
  console.log(summary.join(' | '), `| portfolio_projects=${snap.projects.projects.length}`);
}
