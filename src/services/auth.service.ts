// src/services/auth.service.ts
import { api } from "../lib/api";
export type LoginPayload = { username: string; password: string };

export type AuthUser = {
  id: number | string;
  name: string;
  email: string;
  username?: string;
  roles: string[];
  permisos_solicitud?: {
    transporte: boolean;
    mantenimiento: boolean;
    combustible: boolean;
    puede_indicar_solicitada_para: boolean;
  } | null;
  unidad?: {
    id: number;
    nombre: string;
    transporte: boolean;
    mantenimiento: boolean;
    combustible: boolean;
  } | null;
};

export function puedeIndicarSolicitadaPara(user?: AuthUser | null): boolean {
  if (!user) return false;
  if (user.permisos_solicitud?.puede_indicar_solicitada_para) return true;
  return (user.roles ?? []).some((r) => r.trim().toLowerCase() === "bancada");
}

export function formatRoleLabel(role?: string | null): string {
  if (!role) return "Usuario";
  const key = role.trim().toLowerCase();
  const labels: Record<string, string> = {
    super_admin: "Super Administrador",
    superadmin: "Super Administrador",
    admin: "Administrador",
    jefe: "Jefatura",
    operativo: "Operativo",
    liquidador: "Liquidador",
    ti: "TI",
    solicitante: "Solicitante",
    propietario_vehiculo: "Propietario de Vehículo",
    bancada: "Bancada",
    motorista: "Motorista",
  };
  return labels[key] ?? role;
}
//

export async function loginRequest(payload: LoginPayload): Promise<AuthUser> {
  const { data } = await api.post("/api/auth/login", payload);
  // { message, token, user }
  localStorage.setItem("auth_token", data.token);
  return data.user as AuthUser;
}

export async function meRequest(): Promise<AuthUser> {
  const { data } = await api.get("/api/auth/me");
  return data as AuthUser;
}

export async function logoutRequest(): Promise<void> {
  try {
    await api.post("/api/auth/logout");
  } finally {
    localStorage.removeItem("auth_token");
  }
}
