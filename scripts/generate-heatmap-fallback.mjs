import fs from 'node:fs';
import path from 'node:path';

const UA = 'Mozilla/5.0 (compatible; AdityaPortfolioSync/1.0)';
const HANDLES = {
  github: 'rajadityaaa23',
  leetcode: 'rajadityaaa23',
  codeforces: '23rajaditya',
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

export async function fetchGitHubPublic(handle) {
  const res = await fetch(`https://github.com/users/${encodeURIComponent(handle)}/contributions`, {
    headers: { 'User-Agent': UA },
  });
  if (!res.ok) throw new Error(`GitHub contributions HTTP ${res.status}`);
  const html = await res.text();
  const idToDate = new Map();
  for (const m of html.matchAll(/<td\b[^>]*>/g)) {
    const tag = m[0];
    const dm = tag.match(/data-date="(\d{4}-\d{2}-\d{2})"/);
    const im = tag.match(/id="([^"]+)"/);
    if (dm && im) idToDate.set(im[1], dm[1]);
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
  return { ok: true, days, source: 'public-contributions' };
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
    remoteStreak: Number(cal.streak) || 0,
    remoteActiveDays: Number(cal.totalActiveDays) || Object.keys(days).length,
  };
}

export async function fetchCodeforces(handle) {
  const res = await fetch(`https://codeforces.com/api/user.status?handle=${encodeURIComponent(handle)}&from=1&count=10000`, {
    headers: { 'User-Agent': UA },
  });
  if (!res.ok) throw new Error(`Codeforces API HTTP ${res.status}`);
  const data = await res.json();
  if (data.status !== 'OK' || !Array.isArray(data.result)) {
    throw new Error(`Codeforces status: ${data.comment || data.status}`);
  }
  const days = {};
  for (const sub of data.result) {
    if (!sub || typeof sub.creationTimeSeconds !== 'number') continue;
    const date = epochToIstDate(sub.creationTimeSeconds);
    days[date] = (days[date] || 0) + 1;
  }
  return { ok: true, days };
}

export async function fetchCodeChef(handle) {
  const res = await fetch(`https://www.codechef.com/users/${encodeURIComponent(handle)}`, {
    headers: { 'User-Agent': UA },
  });
  if (!res.ok) throw new Error(`CodeChef HTTP ${res.status}`);
  const html = await res.text();
  const match = html.match(/var\s+userDailySubmissionsStats\s*=\s*(\[[^\;]+\]);/);
  if (!match) throw new Error('CodeChef userDailySubmissionsStats not found');
  const arr = JSON.parse(match[1]);
  const days = {};
  for (const item of arr) {
    const date = normalizeIsoDate(item?.date);
    const val = Number(item?.value) || 0;
    if (date && val > 0) days[date] = val;
  }
  return { ok: true, days };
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
  return { ok: true, days };
}

export async function buildLiveSnapshot() {
  const now = new Date().toISOString();
  const labels = {
    github: 'GitHub',
    leetcode: 'LeetCode',
    codeforces: 'Codeforces',
    codechef: 'CodeChef',
    hackerrank: 'HackerRank',
  };
  const unitLabels = {
    github: 'contributions',
    leetcode: 'submissions',
    codeforces: 'submissions',
    codechef: 'submissions',
    hackerrank: 'submissions',
  };

  const results = await Promise.allSettled([
    fetchGitHubPublic(HANDLES.github),
    fetchLeetCode(HANDLES.leetcode),
    fetchCodeforces(HANDLES.codeforces),
    fetchCodeChef(HANDLES.codechef),
    fetchHackerRank(HANDLES.hackerrank),
  ]);

  const keys = ['github', 'leetcode', 'codeforces', 'codechef', 'hackerrank'];
  const platforms = {};
  keys.forEach((key, i) => {
    const r = results[i];
    if (r.status === 'fulfilled') {
      platforms[key] = {
        label: labels[key],
        unit: unitLabels[key],
        handle: HANDLES[key],
        url: PROFILE_URLS[key],
        ok: true,
        syncedAt: now,
        source: r.value.source || 'api',
        days: r.value.days,
      };
    } else {
      platforms[key] = {
        label: labels[key],
        unit: unitLabels[key],
        handle: HANDLES[key],
        url: PROFILE_URLS[key],
        ok: false,
        syncedAt: now,
        error: r.reason?.message || 'Fetch error',
        days: {},
      };
    }
  });

  return {
    generatedAt: now,
    timezone: 'Asia/Kolkata',
    syncMode: 'baseline-snapshot',
    platforms,
  };
}

const isMain = import.meta.url === `file://${process.argv[1]}`;
if (isMain) {
  const outPath = path.resolve(process.cwd(), 'public/data/heatmap-fallback.json');
  fs.mkdirSync(path.dirname(outPath), { recursive: true });
  const payload = await buildLiveSnapshot();
  fs.writeFileSync(outPath, JSON.stringify(payload, null, 2) + '\n', 'utf8');
  const summary = Object.entries(payload.platforms).map(([k, v]) => {
    const sum = Object.values(v.days).reduce((a, b) => a + b, 0);
    return `${k}: ok=${v.ok} days=${Object.keys(v.days).length} total=${sum}`;
  });
  console.log('Wrote', outPath);
  console.log(summary.join(' | '));
}
