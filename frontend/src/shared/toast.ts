import { toast } from "sonner";

const duration = 4200;

export const notifications = {
  success: (message: string) => toast.success(message, { duration, id: `success:${message}` }),
  error: (message: string) => toast.error(message, { duration: 6000, id: `error:${message}` }),
  warning: (message: string) => toast.warning(message, { duration: 5200, id: `warning:${message}` }),
  info: (message: string) => toast.info(message, { duration, id: `info:${message}` }),
};
