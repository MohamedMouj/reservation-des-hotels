import api from '../api';

class VilleService {
  async getVilles() {
    const response = await api.get('/villes');
    return response.data;
  }

  async getResultatsVille(slug, criteres = {}) {
    const response = await api.get(`/villes/${encodeURIComponent(slug)}`, { params: criteres });
    return response.data;
  }
}

const villeService = new VilleService();

export default villeService;
