import api from '../api';

class GalleryPhotoService {
  getPhotoUrl(path) {
    const apiBaseUrl = api.defaults.baseURL;
    const baseUrl = /^https?:\/\//i.test(apiBaseUrl)
      ? apiBaseUrl
      : window.location.origin;
    return new URL(`/storage/${path}`, baseUrl).toString();
  }

  async televerserPhotosHotel(hotelId, files) {
    return this.televerserPhotos(`/gerant/hotels/${hotelId}/photos`, files);
  }

  async supprimerPhotoHotel(hotelId, photoId) {
    return this.modifierPhoto(`/gerant/hotels/${hotelId}/photos/${photoId}`, 'delete');
  }

  async definirCouvertureHotel(hotelId, photoId) {
    return this.modifierPhoto(`/gerant/hotels/${hotelId}/photos/${photoId}/cover`, 'patch');
  }

  async reordonnerPhotosHotel(hotelId, photoIds) {
    const response = await api.patch(`/gerant/hotels/${hotelId}/photos/order`, {
      photo_ids: photoIds,
    });
    return response.data.photos;
  }

  async televerserPhotosChambre(hotelId, chambreId, files) {
    return this.televerserPhotos(`/gerant/hotels/${hotelId}/rooms/${chambreId}/photos`, files);
  }

  async supprimerPhotoChambre(hotelId, chambreId, photoId) {
    return this.modifierPhoto(
      `/gerant/hotels/${hotelId}/rooms/${chambreId}/photos/${photoId}`,
      'delete'
    );
  }

  async definirCouvertureChambre(hotelId, chambreId, photoId) {
    return this.modifierPhoto(
      `/gerant/hotels/${hotelId}/rooms/${chambreId}/photos/${photoId}/cover`,
      'patch'
    );
  }

  async reordonnerPhotosChambre(hotelId, chambreId, photoIds) {
    const response = await api.patch(
      `/gerant/hotels/${hotelId}/rooms/${chambreId}/photos/order`,
      { photo_ids: photoIds }
    );
    return response.data.photos;
  }

  async televerserPhotos(url, files) {
    const formData = new FormData();
    files.forEach((file) => formData.append('photos[]', file));
    const response = await api.post(url, formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    return response.data.photos;
  }

  async modifierPhoto(url, method) {
    const response = method === 'delete'
      ? await api.delete(url)
      : await api.patch(url);
    return response.data.photos;
  }
}

const galleryPhotoService = new GalleryPhotoService();

export default galleryPhotoService;
