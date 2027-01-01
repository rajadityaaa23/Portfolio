import {
  fetchGitHubContributions,
  fetchGitHubPortfolioProjects,
  fetchLeetCode,
  fetchCodeforces,
  fetchCodeChef,
  fetchHackerRank,
} from './generate-heatmap-fallback.mjs';

const targetBase = (process.env.CPANEL_API_BASE || '').replace(/\/+$/, '');
const secret = (process.env.CPANEL_SYNC_SECRET || '').trim();
const ghToken = (process.env.GH_CONTRIB_TOKEN || '').trim();

if (!targetBase || !secret) {
  console.log('[sync-archive-mirror] CPANEL_API_BASE or CPANEL_SYNC_SECRET not configured; skipping mirror push.');
  process.exit(0);
}

const handles = {
  github: 'rajadityaaa23',
  leetcode: 'rajadityaaa23',
  codeforces: 'rajadityaaa23',
  codechef: 'rajadityaaa23',
  hackerrank: 'rajadityaaa23',
};

const settled = await Promise.allSettled([
  fetchGitHubContributions(handles.github, ghToken),
  fetchLeetCode(handles.leetcode),
  fetchCodeforces(handles.codeforces),
  fetchCodeChef(handles.codechef),
  fetchHackerRank(handles.hackerrank),
]);

const keys = ['github', 'leetcode', 'codeforces', 'codechef', 'hackerrank'];
const platforms = {};
keys.forEach((k, idx) => {
  const r = settled[idx];
  platforms[k] = r.status === 'fulfilled' ? r.value : { ok: false, error: r.reason?.message || 'Fetch error' };
});

const hmRes = await fetch(`${targetBase}/api/heatmap.php`, {
  method: 'POST',
  headers: { 'Content-Type': 'application/json', 'X-Heatmap-Secret': secret },
  body: JSON.stringify({ platforms }),
});
if (!hmRes.ok) {
  throw new Error(`POST ${targetBase}/api/heatmap.php failed HTTP ${hmRes.status}`);
}

const projects = await fetchGitHubPortfolioProjects(handles.github, ghToken);
const prRes = await fetch(`${targetBase}/api/projects.php`, {
  method: 'POST',
  headers: { 'Content-Type': 'application/json', 'X-Heatmap-Secret': secret },
  body: JSON.stringify({ projects }),
});
if (!prRes.ok) {
  throw new Error(`POST ${targetBase}/api/projects.php failed HTTP ${prRes.status}`);
}

console.log('[sync-archive-mirror] Mirrored heatmap &', projects.length, 'portfolio-topic projects cleanly.');
