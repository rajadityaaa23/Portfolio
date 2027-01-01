import { existsSync } from "node:fs";
import { readFile } from "node:fs/promises";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { createTool } from "@voltagent/core";
import { z } from "zod";

const PORTFOLIO_ORIGIN = (process.env.PORTFOLIO_ORIGIN || "https://rajadityaaa23.dev").replace(/\/+$/, "");

function resolveFallbackDataFile(filename: string): string | null {
  const startDir = path.dirname(fileURLToPath(import.meta.url));
  const candidates = [
    path.resolve(startDir, "..", "..", "..", "public", "data", filename),
    path.resolve(startDir, "..", "..", "public", "data", filename),
    path.resolve(process.cwd(), "..", "public", "data", filename),
    path.resolve(process.cwd(), "public", "data", filename),
  ];
  return candidates.find((p) => existsSync(p)) ?? null;
}

/**
 * Fetches live portfolio JSON from rajadityaaa23.dev and falls back to the local static snapshot.
 */
async function fetchPortfolioJson<T>(apiPath: string, fallbackFile: string): Promise<{ source: "live" | "fallback"; payload: T }> {
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), 3500);
  try {
    const res = await fetch(`${PORTFOLIO_ORIGIN}${apiPath}`, { signal: controller.signal });
    if (res.ok) {
      return { source: "live", payload: (await res.json()) as T };
    }
  } catch {
    // Fallback cleanly to local snapshot when offline or outside origin reachability
  } finally {
    clearTimeout(timer);
  }

  const localPath = resolveFallbackDataFile(fallbackFile);
  if (!localPath) {
    throw new Error(`Fallback file ${fallbackFile} not found relative to portfolio-agent`);
  }
  const raw = await readFile(localPath, "utf-8");
  return { source: "fallback", payload: JSON.parse(raw) as T };
}

export const getPortfolioProfile = createTool({
  name: "getPortfolioProfile",
  description: "Get Aditya Raj's core profile, education, skills domains, semester roadmap summary, and contact channels.",
  parameters: z.object({}),
  execute: async () => ({
    name: "Aditya Raj",
    role: "Aspiring Software Engineer & AI/ML Student",
    university: "Chandigarh University, Uttar Pradesh",
    degree: "B.Tech CSE (AI/ML) with Microsoft (2026 - 2030, 8 Semesters, 170 Credits)",
    website: "https://rajadityaaa23.dev",
    email: "23rajaditya@gmail.com",
    links: {
      github: "https://github.com/rajadityaaa23",
      linkedin: "https://www.linkedin.com/in/rajadityaaa23/",
      x: "https://x.com/rajadityaaa23",
      instagram: "https://www.instagram.com/rajadityaaa23",
      leetcode: "https://leetcode.com/u/rajadityaaa23/",
      codeforces: "https://codeforces.com/profile/rajadityaaa23",
      codechef: "https://www.codechef.com/users/rajadityaaa23",
      hackerrank: "https://www.hackerrank.com/profile/rajadityaaa23",
    },
    skillDomains: [
      "01 Programming Foundations (C completed Sem 01, Python in progress Sem 02, C++ learning, Java/TS/C# upcoming)",
      "02 Microsoft Azure & Cloud (AZ-900 Certified, Cybersecurity, AWS, Docker, DevOps roadmap)",
      "03 Core Systems & DSA (DSA I/II, OS, Computer Networks, System Design)",
      "04 Web & UI Engineering (Frontend web & component frameworks)",
      "05 APIs & Database Engines (SQL, REST APIs, distributed systems)",
      "06 Machine Learning & GenAI (ML, NLP, Deep Learning, GANs)",
    ],
  }),
});

export const getPortfolioProjects = createTool({
  name: "getPortfolioProjects",
  description: "Get Aditya Raj's featured portfolio projects and dynamically synced GitHub portfolio repositories.",
  parameters: z.object({}),
  execute: async () => {
    const featuredProjects = [
      {
        track: "Freelance · Client Work",
        title: "Galaxy Green — Real Estate Portal",
        url: "https://galaxygreen.in",
        repo: "https://github.com/aditiwary/Galaxy-Green",
        stack: ["TanStack Start", "React 19", "TypeScript", "Tailwind CSS", "MySQL"],
      },
      {
        track: "Hackathon Project",
        title: "AICCM — AI Creator Marketplace",
        repo: "https://github.com/rajadityaaa23/AICCM",
        stack: ["Next.js 16", "React 19", "Express", "MySQL", "Zod"],
      },
      {
        track: "Hobby · Extra Work",
        title: "India Weather App",
        repo: "https://github.com/rajadityaaa23/india-weather-app",
        stack: ["React", "JavaScript", "Axios"],
      },
      {
        track: "College Assignments Stack",
        title: "Hospital Pharmacy Stock System, ATM Banking Program, Area Calculator",
        repos: [
          { name: "Hospital Pharmacy Stock System", repo: "https://github.com/rajadityaaa23/hospital-pharmacy-stock-system", lang: "C" },
          { name: "ATM Banking Program", repo: "https://github.com/rajadityaaa23/atm-program", lang: "C" },
          { name: "Area Calculator", repo: "https://github.com/rajadityaaa23/area-calculator", lang: "JavaScript" },
        ],
        stack: ["C", "JavaScript", "HTML/CSS"],
      },
    ];
    const dynamic = await fetchPortfolioJson<{ projects?: unknown[] }>("/api/projects.php", "projects-fallback.json");
    return {
      source: dynamic.source,
      featuredProjects,
      syncedGitHubProjects: dynamic.payload.projects || [],
    };
  },
});

export const getPortfolioCertifications = createTool({
  name: "getPortfolioCertifications",
  description: "Get Aditya Raj's verified LinkedIn licenses/certifications and Microsoft Azure certification milestones.",
  parameters: z.object({}),
  execute: async () => {
    const certs = await fetchPortfolioJson<Record<string, unknown>>("/api/certs.php", "certifications-fallback.json");
    return {
      source: certs.source,
      data: certs.payload,
      azureTrackRoadmap: [
        "AZ-900: Azure Fundamentals (Certified, Nov 25, 2026)",
        "AI-900: Azure AI Fundamentals (Sem 2 End)",
        "DP-900: Azure Data Fundamentals (Sem 3 End)",
        "AI-102: Azure AI Engineer Associate (Sem 5-6)",
        "DP-203: Azure Data Engineer Associate (Sem 7)",
        "AZ-400: DevOps Engineer Expert (Sem 7-8)",
      ],
    };
  },
});

export const getCodingActivityStats = createTool({
  name: "getCodingActivityStats",
  description: "Get coding activity heatmap totals per platform (GitHub, LeetCode, Codeforces, CodeChef, HackerRank).",
  parameters: z.object({
    platform: z
      .enum(["overall", "github", "leetcode", "codeforces", "codechef", "hackerrank"])
      .optional()
      .describe("Optional platform filter"),
  }),
  execute: async ({ platform = "overall" }) => {
    type PlatformEntry = { label?: string; unit?: string; handle?: string; days?: Record<string, number> };
    const hm = await fetchPortfolioJson<{ generatedAt?: string; platforms?: Record<string, PlatformEntry> }>(
      "/api/heatmap.php",
      "heatmap-fallback.json"
    );
    const platforms = hm.payload.platforms || {};
    const summary: Record<string, { label: string; totalEvents: number; activeDays: number }> = {};
    let overallEvents = 0;

    for (const [key, entry] of Object.entries(platforms)) {
      const days = entry.days || {};
      const total = Object.values(days).reduce((acc, n) => acc + (Number(n) || 0), 0);
      overallEvents += total;
      summary[key] = {
        label: entry.label || key,
        totalEvents: total,
        activeDays: Object.keys(days).length,
      };
    }

    return {
      source: hm.source,
      generatedAt: hm.payload.generatedAt || null,
      filter: platform,
      overallEvents,
      platforms: platform === "overall" ? summary : { [platform]: summary[platform] || null },
    };
  },
});
