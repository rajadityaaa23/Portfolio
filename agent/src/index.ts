import "dotenv/config";
import { Agent, Memory, VoltAgent, VoltAgentObservability, VoltOpsClient } from "@voltagent/core";
import { LibSQLMemoryAdapter, LibSQLObservabilityAdapter } from "@voltagent/libsql";
import { createPinoLogger } from "@voltagent/logger";
import { honoServer } from "@voltagent/server-hono";
import {
  getCodingActivityStats,
  getPortfolioCertifications,
  getPortfolioProfile,
  getPortfolioProjects,
} from "./tools/portfolio.js";

const VALID_LOG_LEVELS = ["fatal", "error", "warn", "info", "debug", "trace"] as const;
type ValidLogLevel = (typeof VALID_LOG_LEVELS)[number];
const envLogLevel = process.env.LOG_LEVEL;
const logLevel: ValidLogLevel =
  envLogLevel && (VALID_LOG_LEVELS as readonly string[]).includes(envLogLevel)
    ? (envLogLevel as ValidLogLevel)
    : "info";

const logger = createPinoLogger({
  name: "portfolio-agent",
  level: logLevel,
});

const memory = new Memory({
  storage: new LibSQLMemoryAdapter({
    url: "file:./.voltagent/memory.db",
    logger: logger.child({ component: "libsql" }),
  }),
});

const observability = new VoltAgentObservability({
  storage: new LibSQLObservabilityAdapter({
    url: "file:./.voltagent/observability.db",
  }),
});

function resolveModelId(): string {
  const explicit = process.env.VOLTAGENT_MODEL?.trim();
  if (explicit) return explicit;
  if (process.env.GOOGLE_GENERATIVE_AI_API_KEY?.trim()) return "google/gemini-2.0-flash";
  if (process.env.OPENAI_API_KEY?.trim()) return "openai/gpt-4o-mini";
  return "ollama/qwen3:14b-q4_K_M";
}

const activeModel = resolveModelId();

const portfolioAgent = new Agent({
  id: "portfolio",
  name: "Portfolio Assistant",
  instructions:
    "You are Aditya Raj's portfolio assistant for rajadityaaa23.dev. Answer clearly and accurately using your portfolio tools before stating project, certification, skill, or coding-activity facts.",
  model: activeModel,
  tools: [
    getPortfolioProfile,
    getPortfolioProjects,
    getPortfolioCertifications,
    getCodingActivityStats,
  ],
  memory,
});

const allowedOrigins = [
  "https://rajadityaaa23.dev",
  "https://www.rajadityaaa23.dev",
  "http://localhost:3000",
  "http://127.0.0.1:3000",
  "http://localhost:3141",
  "http://127.0.0.1:3141",
  "http://localhost:4173",
  "http://127.0.0.1:4173",
  "http://127.0.0.1:4194",
  "https://console.voltagent.dev",
];

new VoltAgent({
  agents: {
    portfolio: portfolioAgent,
  },
  server: honoServer({
    port: Number(process.env.PORT) || 3141,
    cors: {
      origin: (origin) => (!origin || allowedOrigins.includes(origin) ? origin || "*" : undefined),
      allowMethods: ["GET", "POST", "OPTIONS"],
      allowHeaders: ["Content-Type", "Authorization", "x-voltagent-dev"],
    },
    configureApp: (app) => {
      app.get("/api/health", (c) =>
        c.json({
          ok: true,
          agent: "portfolio",
          model: activeModel,
          mode: activeModel.startsWith("ollama/") ? "local-ollama" : "cloud-api",
        })
      );
    },
  }),
  logger,
  observability,
  ...(process.env.VOLTAGENT_PUBLIC_KEY && process.env.VOLTAGENT_SECRET_KEY
    ? {
        voltOpsClient: new VoltOpsClient({
          publicKey: process.env.VOLTAGENT_PUBLIC_KEY,
          secretKey: process.env.VOLTAGENT_SECRET_KEY,
        }),
      }
    : {}),
});
