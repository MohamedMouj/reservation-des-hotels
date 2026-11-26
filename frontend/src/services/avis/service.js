import api from '../api';

class AvisService {
  async ajouterAvis(hotelId, avis) {
    const response = await api.post(`/hotels/${hotelId}/avis`, avis);
    return response.data;
  }

  async getAvis(hotelId, page = 1) {
    const response = await api.get(`/hotels/${hotelId}/avis`, { params: { page } });
    return response.data;
  }
}

const avisService = new AvisService();

export default avisService;
