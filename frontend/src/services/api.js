import axios from 'axios';

const localDevelopmentApiUrl = 'http://127.0.0.1:8000/api';
const configuredApiUrl = process.env.REACT_APP_API_URL;
const apiBaseUrl = configuredApiUrl
  || (process.env.NODE_ENV === 'development' ? localDevelopmentApiUrl : '/api');

const api = axios.create({
  baseURL: apiBaseUrl,
  headers: {
    'Content-Type': 'application/json',
    'Accept': 'application/json',
  },
});

api.interceptors.request.use((config) => {
  const token = localStorage.getItem('token');
  if (token) {
    config.headers.Authorization = `Bearer ${token}`;
  }
  return config;
});

export default api;