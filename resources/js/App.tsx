import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { useState } from 'react';
import { Route, Routes } from 'react-router';
import { Layout } from './components/Layout';
import { ApiError } from './lib/api';
import { DiagnosticPage } from './pages/DiagnosticPage';
import { HistoryPage } from './pages/HistoryPage';
import { HomePage } from './pages/HomePage';
import { NotFoundPage } from './pages/NotFoundPage';

export function createQueryClient(): QueryClient {
    return new QueryClient({
        defaultOptions: {
            queries: {
                // Les erreurs métier (4xx) ne se corrigent pas en réessayant.
                retry: (failureCount, error) =>
                    failureCount < 2 && !(error instanceof ApiError && error.status >= 400 && error.status < 500),
                refetchOnWindowFocus: false,
            },
            mutations: { retry: false },
        },
    });
}

export function App() {
    const [queryClient] = useState(createQueryClient);

    return (
        <QueryClientProvider client={queryClient}>
            <Routes>
                <Route element={<Layout />}>
                    <Route index element={<HomePage />} />
                    <Route path="historique" element={<HistoryPage />} />
                    <Route path="diagnostic" element={<DiagnosticPage />} />
                    <Route path="*" element={<NotFoundPage />} />
                </Route>
            </Routes>
        </QueryClientProvider>
    );
}
