export default function NotFound() {
  return (
    <main
      className="min-h-screen w-full flex flex-col items-center justify-center px-6 text-center bg-[#05070a] text-[#dfe7e0]"
      style={{ backgroundColor: "#05070a", color: "#dfe7e0" }}
    >
      <p className="text-[11px] uppercase tracking-[0.28em] text-[#78837c] mb-3">
        Error 404
      </p>
      <h1 className="text-3xl sm:text-4xl font-normal tracking-tight text-[#dfe7e0] mb-3">
        Pathway Not Found
      </h1>
      <p className="text-sm text-[#9aa5a0] max-w-md mb-7">
        The requested route does not exist in this portfolio space.
      </p>
      {/* eslint-disable-next-line @next/next/no-html-link-for-pages */}
      <a
        href="/"
        className="inline-flex items-center gap-2 px-5 py-2.5 rounded-full text-xs font-medium uppercase tracking-[0.18em] border border-[#e0231c]/60 bg-[#e0231c]/15 text-[#dfe7e0] hover:bg-[#e0231c]/25 transition-colors"
      >
        Return to Sanctuary
      </a>
    </main>
  );
}
