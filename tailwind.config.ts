import type { Config } from "tailwindcss";

const config: Config = {
  content: ["./app/**/*.{js,ts,jsx,tsx,mdx}"],
  theme: {
    extend: {
      colors: {
        obsidian: "#05070a",
        crimson: "#e0231c",
        bone: "#dfe7e0",
      },
    },
  },
  plugins: [],
};

export default config;
