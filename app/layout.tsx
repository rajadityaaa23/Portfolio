import type { Metadata, Viewport } from "next";
import "./globals.css";

export const metadata: Metadata = {
  title: "Aditya Raj — Aspiring Software & AI/ML Engineer | 3D Portfolio",
  description:
    "Interactive 3D Kyoto Temple Walk & Portfolio of Aditya Raj — Aspiring Software Engineer and AI/ML Student at Chandigarh University.",
  keywords: [
    "Aditya Raj",
    "Portfolio",
    "Software Engineer",
    "AI/ML Engineer",
    "Chandigarh University",
    "3D WebGL",
    "Three.js",
    "Interactive Portfolio",
  ],
  authors: [{ name: "Aditya Raj" }],
  manifest: "/site.webmanifest",
  icons: {
    icon: [
      { url: "/favicon.ico", sizes: "48x48" },
      { url: "/favicon.svg", type: "image/svg+xml" },
      { url: "/favicon-32x32.png", type: "image/png", sizes: "32x32" },
      { url: "/favicon-48x48.png", type: "image/png", sizes: "48x48" },
    ],
    apple: [{ url: "/apple-touch-icon.png", sizes: "180x180" }],
  },
  openGraph: {
    title: "Aditya Raj — Aspiring Software & AI/ML Engineer | Portfolio",
    description:
      "Portfolio of Aditya Raj — Aspiring Software Engineer and AI/ML Student at Chandigarh University.",
    url: "https://rajadityaaa23.dev/",
    type: "website",
    images: [
      {
        url: "https://rajadityaaa23.dev/og-image.png",
        width: 1200,
        height: 630,
        alt: "Aditya Raj — Software & AI/ML Engineer (AR)",
      },
    ],
  },
  twitter: {
    card: "summary_large_image",
    creator: "@rajadityaaa23",
    title: "Aditya Raj — Aspiring Software & AI/ML Engineer | Portfolio",
    description:
      "Portfolio of Aditya Raj — Aspiring Software Engineer and AI/ML Student at Chandigarh University.",
    images: ["https://rajadityaaa23.dev/og-image.png"],
  },
};

export const viewport: Viewport = {
  themeColor: "#05070a",
  width: "device-width",
  initialScale: 1,
};

export default function RootLayout({
  children,
}: Readonly<{
  children: React.ReactNode;
}>) {
  return (
    <html lang="en" className="dark bg-[#05070a]" suppressHydrationWarning>
      <body
        suppressHydrationWarning
        className="bg-[#05070a] text-[#dfe7e0] fixed inset-0 w-full h-full m-0 p-0 overflow-hidden antialiased"
      >
        {children}
      </body>
    </html>
  );
}


