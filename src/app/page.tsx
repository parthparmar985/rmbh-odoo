export default function Home() {
  return (
    <main className="flex min-h-screen flex-col items-center justify-center p-24 bg-slate-50">
      <div className="z-10 max-w-5xl w-full items-center justify-between font-mono text-sm lg:flex">
        <div className="flex flex-col items-center justify-center w-full space-y-8">
          <h1 className="text-4xl font-bold text-slate-900 tracking-tight">Welcome to VendorBridge ERP</h1>
          <p className="text-lg text-slate-600 max-w-2xl text-center">
            The next-generation Procurement & Vendor Management ERP. Register vendors, manage RFQs, 
            process quotations, and streamline approvals all in one place.
          </p>
          <div className="flex space-x-4">
            <a href="/login" className="px-6 py-3 bg-slate-900 text-white rounded-md font-medium hover:bg-slate-800 transition-colors">
              Login
            </a>
            <a href="/signup" className="px-6 py-3 bg-white text-slate-900 border border-slate-200 rounded-md font-medium hover:bg-slate-50 transition-colors">
              Signup
            </a>
          </div>
        </div>
      </div>
    </main>
  );
}
