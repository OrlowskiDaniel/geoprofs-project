using GeoProfs.Desktop.Models;
using System;
using System.Collections.Generic;
using System.Linq;
using System.Text;
using System.Threading.Tasks;
using GeoProfs.Desktop.Models;

namespace GeoProfs.Desktop.Services
{

    // This is the boundary between WPF app and backend
    // The ViewModel only ever talks to this interface, never to HttpClient or to MockGeoProfsApiClient directly
    // That is what makes the swap to the real API a oneline change later
    public interface IGeoProfsApiClient
    {

        // POST /api/auth/login
        Task<LoginResponse> LoginAsync(string username, string password);

        // GET /api/manager/leave-requests
        Task<List<LeaveRequest>> GetPendingApprovalsAsync();

        // GET /api/departmentLeaves
        Task<DepartmentLeavesResponse> GetDepartmentLeavesAsync();

        // GET /api/leave-types
        Task<List<LeaveRequestType>> GetLeaveTypesAsync();

        // POST /api/approvals/{id}/approve
        Task ApproveAsync(int id);

        // POST /api/approvals/{id}/reject
        Task RejectAsync(int id, string reason);

        // GET /api/manager/planning?date=...&date_end=...
        Task<StaffingPlanningResponse> GetPlanningAsync(DateTime date, DateTime? dateEnd = null);

        // GET /api/manager/notifications
        Task<List<Notification>> GetManagerNotificationsAsync();

        // POST /api/manager/notifications/{id}/read
        Task<Notification> MarkNotificationAsReadAsync(int id);

        // GET /api/manager/export?format=...&period=...
        Task<(byte[] Content, string? FileName)> ExportManagerDataAsync(string format, string period);

    }
}
