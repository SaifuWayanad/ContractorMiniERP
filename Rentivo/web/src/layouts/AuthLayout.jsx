import { Outlet } from 'react-router-dom'
import { Truck } from 'lucide-react'
import background from '../assets/login-bg.svg'

export default function AuthLayout() {
  return (
    <div className="relative min-h-screen overflow-hidden bg-slate-950 text-white">
      <img src={background} alt="" aria-hidden="true" className="absolute inset-0 h-full w-full object-cover" />
      <div className="absolute inset-0 bg-slate-950/45" />
      <div className="absolute inset-0 bg-gradient-to-r from-slate-950/85 via-slate-950/40 to-transparent" />

      <div className="relative z-10 flex min-h-screen flex-col px-6 py-8 sm:px-10 lg:px-14">
        <header className="flex items-center gap-3">
          <span className="flex h-9 w-9 items-center justify-center rounded-lg bg-white shadow-lg shadow-primary-600/30">
            <Truck className="h-5 w-5 text-primary-600" />
          </span>
          <span className="text-lg font-bold tracking-wide">RENTIVO</span>
        </header>

        <main className="flex flex-1 items-center py-10">
          <div className="grid w-full grid-cols-1 items-center gap-12 lg:grid-cols-2">
            <section className="hidden max-w-xl lg:block">
              <h1 className="text-5xl font-bold leading-tight tracking-tight xl:text-6xl">
                Welcome to<br />Rentivo
              </h1>
              <p className="mt-6 text-lg leading-relaxed text-slate-300">
                Rentivo keeps your rental equipment moving. Track scaffolding, props and formwork from the
                warehouse to every site, bill returns accurately, and always know what&apos;s out and what&apos;s owed.
              </p>
            </section>

            <div className="flex min-w-0 justify-center lg:justify-end lg:pr-6 xl:pr-16">
              <div className="w-full max-w-md rounded-2xl bg-slate-900/75 p-8 shadow-2xl ring-1 ring-white/10 backdrop-blur-md">
                <Outlet />
              </div>
            </div>
          </div>
        </main>

        <footer className="text-xs text-slate-400">© {new Date().getFullYear()} All rights reserved to Pixamaze</footer>
      </div>
    </div>
  )
}
