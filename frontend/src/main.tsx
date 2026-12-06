
import { StrictMode } from "react";
import { createRoot } from "react-dom/client";

import "./index.css";
import "./App.css";

import App from "./App";
import { Toaster } from "sonner";

createRoot(document.getElementById("root")!).render(
  <StrictMode>
    <App />
    <Toaster
      position="top-right"
      theme="light"
      richColors
      closeButton
      duration={4200}
      visibleToasts={4}
      offset={{ top: 20, right: 20 }}
      mobileOffset={{ top: 12, right: 12, left: 12 }}
      toastOptions={{ className: "fst-toast", style: { fontFamily: "inherit" } }}
    />
  </StrictMode>
);
