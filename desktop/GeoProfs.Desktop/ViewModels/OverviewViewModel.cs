using GeoProfs.Desktop.Common;
using GeoProfs.Desktop.Models;
using GeoProfs.Desktop.Services;
using System;
using System.Collections.Generic;
using System.Collections.ObjectModel;
using System.Linq;
using System.Net.Http;
using System.Text.Json;
using System.Threading.Tasks;

namespace GeoProfs.Desktop.ViewModels
{
    public class OverviewViewModel : ViewModelBase
    {
        private readonly IGeoProfsApiClient _apiClient;
        private readonly NotificationsViewModel _notificationState;
        private bool _isLoading;
        private string? _errorMessage;
        private string _department = "Your department";
        private int _pendingLeaveRequestCount;
        private string _selectedLeaveType = "All leave types";
        private readonly List<OverviewLeaveItem> _allCurrentLeave = new();
        private readonly List<OverviewLeaveItem> _allUpcomingLeave = new();

        public ObservableCollection<OverviewLeaveItem> CurrentLeave { get; } = new();
        public ObservableCollection<OverviewLeaveItem> UpcomingLeave { get; } = new();
        public ObservableCollection<string> LeaveTypes { get; } = new() { "All leave types" };

        public bool IsLoading
        {
            get => _isLoading;
            private set => SetProperty(ref _isLoading, value);
        }

        public string? ErrorMessage
        {
            get => _errorMessage;
            private set => SetProperty(ref _errorMessage, value);
        }

        public string Department
        {
            get => _department;
            private set => SetProperty(ref _department, value);
        }

        public int CurrentLeaveCount => _allCurrentLeave.Count;
        public int UpcomingLeaveCount => _allUpcomingLeave.Count;
        public int PendingLeaveRequestCount
        {
            get => _pendingLeaveRequestCount;
            private set => SetProperty(ref _pendingLeaveRequestCount, value);
        }

        public string SelectedLeaveType
        {
            get => _selectedLeaveType;
            set
            {
                if (SetProperty(ref _selectedLeaveType, value))
                {
                    ApplyLeaveTypeFilter();
                }
            }
        }

        public NotificationsViewModel NotificationState => _notificationState;

        public OverviewViewModel(IGeoProfsApiClient apiClient, NotificationsViewModel notificationState)
        {
            _apiClient = apiClient;
            _notificationState = notificationState;

            _ = LoadAsync();
        }

        private async Task LoadAsync()
        {
            IsLoading = true;
            ErrorMessage = null;

            try
            {
                var today = DateTime.Today;
                // Fetch dashboard data concurrently.
                var acceptedLeavesTask = _apiClient.GetDepartmentLeavesAsync();
                var pendingRequestsTask = _apiClient.GetPendingApprovalsAsync();
                var planningTask = _apiClient.GetPlanningAsync(today, today.AddDays(60));
                var leaveTypesTask = _apiClient.GetLeaveTypesAsync();
                await Task.WhenAll(acceptedLeavesTask, pendingRequestsTask, planningTask, leaveTypesTask);

                var acceptedLeaves = await acceptedLeavesTask;
                var pendingRequests = await pendingRequestsTask;
                var planning = await planningTask;
                var leaveTypes = await leaveTypesTask;
                Department = string.IsNullOrWhiteSpace(planning.Department) ? "Your department" : planning.Department;
                PendingLeaveRequestCount = pendingRequests.Count;

                foreach (var leaveType in leaveTypes
                    .Where(leaveType => !string.IsNullOrWhiteSpace(leaveType.Name))
                    .OrderBy(leaveType => leaveType.Name))
                {
                    LeaveTypes.Add(leaveType.Name);
                }

                // Keep the full lists so the selected type can be changed without reloading.
                _allCurrentLeave.Clear();
                _allCurrentLeave.AddRange(acceptedLeaves.Leaves
                    .Where(leave => leave.StartDate.Date <= today && leave.EndDate.Date >= today)
                    .OrderBy(leave => leave.EmployeeName)
                    .Select(leave => new OverviewLeaveItem(leave, "On leave")));

                _allUpcomingLeave.Clear();
                _allUpcomingLeave.AddRange(acceptedLeaves.Leaves
                    .Where(leave => leave.StartDate.Date > today)
                    .OrderBy(leave => leave.StartDate)
                    .ThenBy(leave => leave.EmployeeName)
                    .Select(leave => new OverviewLeaveItem(leave, "Upcoming")));

                OnPropertyChanged(nameof(CurrentLeaveCount));
                OnPropertyChanged(nameof(UpcomingLeaveCount));
                ApplyLeaveTypeFilter();
            }
            catch (ApiException ex)
            {
                ErrorMessage = ex.Message;
            }
            catch (HttpRequestException ex)
            {
                ErrorMessage = $"Could not reach the overview API: {ex.Message}";
            }
            catch (JsonException ex)
            {
                ErrorMessage = $"Overview response could not be read: {ex.Message}";
            }
            finally
            {
                IsLoading = false;
            }
        }

        private void ApplyLeaveTypeFilter()
        {
            var showAll = string.IsNullOrWhiteSpace(SelectedLeaveType)
                || SelectedLeaveType == "All leave types";

            CurrentLeave.Clear();
            foreach (var leave in _allCurrentLeave.Where(leave =>
                         showAll || leave.LeaveTypeName == SelectedLeaveType))
            {
                CurrentLeave.Add(leave);
            }

            UpcomingLeave.Clear();
            foreach (var leave in _allUpcomingLeave.Where(leave =>
                         showAll || leave.LeaveTypeName == SelectedLeaveType))
            {
                UpcomingLeave.Add(leave);
            }
        }
    }

    public class OverviewLeaveItem
    {
        public string EmployeeName { get; }
        public string Initials { get; }
        public string LeaveTypeName { get; }
        public string LeaveDescription { get; }
        public string Status { get; }
        public DateTime StartDate { get; }
        public DateTime EndDate { get; }
        public string DateRange => StartDate == EndDate
            ? StartDate.ToString("MMM d")
            : $"{StartDate:MMM d} - {EndDate:MMM d}";

        public OverviewLeaveItem(LeaveRequest leave, string status)
        {
            EmployeeName = leave.EmployeeName;
            Initials = string.Join(string.Empty, EmployeeName
                .Split(' ', StringSplitOptions.RemoveEmptyEntries)
                .Take(2)
                .Select(part => char.ToUpperInvariant(part[0])));
            LeaveTypeName = leave.LeaveType?.Name ?? string.Empty;
            LeaveDescription = string.IsNullOrWhiteSpace(leave.LeaveDescription) ? "Approved leave" : leave.LeaveDescription;
            Status = status;
            StartDate = leave.StartDate.Date;
            EndDate = leave.EndDate.Date;
        }
    }
}
