import api from '../api';

class UserService {
  async login(email, password) {
    const response = await api.post('/login', { email, password });
    const { access_token, user } = response.data;

    localStorage.setItem('token', access_token);
    localStorage.setItem('user', JSON.stringify(user));
    return user;
  }

  async register(name, email, password, password_confirmation, telephone) {
    const response = await api.post('/register', {
      name,
      email,
      password,
      password_confirmation,
      telephone,
    });
    const { access_token, user } = response.data;

    localStorage.setItem('token', access_token);
    localStorage.setItem('user', JSON.stringify(user));
    return user;
  }

  async logout() {
    try {
      await api.post('/logout');
    } finally {
      localStorage.removeItem('token');
      localStorage.removeItem('user');
    }
  }

  isAuthenticated() {
    return Boolean(localStorage.getItem('token'));
  }

  getUser() {
    const storedUser = localStorage.getItem('user');
    return storedUser ? JSON.parse(storedUser) : null;
  }

  async getUtilisateurs(page = 1) {
    const response = await api.get('/admin/users', { params: { page } });
    return response.data;
  }

  async promouvoirAdministrateur(id) {
    const response = await api.post(`/admin/users/${id}/promote`);
    return response.data;
  }

  async promouvoirClient(id) {
    const response = await api.post(`/admin/users/${id}/demote`);
    return response.data;
  }

  async modifierUser(id, donnees) {
    const response = await api.put(`/admin/users/${id}`, donnees);
    return response.data;
  }

  async getStatistiquesAdmin() {
    const response = await api.get('/admin/analytics');
    return response.data;
  }

  async supprimeUser(id) {
    const response = await api.delete(`/admin/users/${id}`);
    return response.data;
  }
}

const userService = new UserService();

export default userService;
