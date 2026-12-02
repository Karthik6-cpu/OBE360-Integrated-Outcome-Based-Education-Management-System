<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

/**
 * Seed realistic OBE360 academic, examination, assessment, and remedial demo data.
 * Uses password_hash() for all demo users and runs inside a single transaction.
 *
 * @return array<string, int> Summary counts of inserted seed rows
 */
function seed_demo_data(PDO $pdo): array
{
    $existingUsers = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($existingUsers > 0) {
        throw new RuntimeException('Database already contains user records. Seeding aborted to avoid duplicate data.');
    }

    $counts = [];
    $pdo->beginTransaction();

    try {
        // --------------------------------------------------------------------
        // 1. Demo Users (1 HOD, 1 Admin, 1 Exam Cell, 2 Faculty, 5 Students)
        // --------------------------------------------------------------------
        $demoUsers = [
            ['Dr. Rajeshwari Menon', 'hod.cse@obe360.edu',     'hod_cs',    'Hod@2026!',     'hod',       'Computer Science & Engineering', null,      'EMP-HOD-01', null],
            ['Arjun Deshmukh',       'admin@obe360.edu',       'admin',     'Admin@2026!',   'admin',     'Administration',                 null,      'EMP-ADM-01', null],
            ['Prof. Arvind Kulkarni','examcell@obe360.edu',    'exam_cell', 'Exam@2026!',    'exam_cell', 'Examination Cell',               null,      'EMP-EXM-01', null],
            ['Dr. Priya Sharma',     'priya.sharma@obe360.edu','fac_sharma','Faculty@2026!', 'faculty',   'Computer Science & Engineering', null,      'EMP-FAC-01', null],
            ['Prof. Vikram Nair',    'vikram.nair@obe360.edu', 'fac_nair',  'Faculty@2026!', 'faculty',   'Computer Science & Engineering', null,      'EMP-FAC-02', null],
            ['Aarav Patel',          '23cs101@obe360.edu',     'stu_101',   'Student@2026!', 'student',   'Computer Science & Engineering', '23CS101', null,         4],
            ['Diya Krishnan',        '23cs102@obe360.edu',     'stu_102',   'Student@2026!', 'student',   'Computer Science & Engineering', '23CS102', null,         4],
            ['Rohan Verma',          '23cs103@obe360.edu',     'stu_103',   'Student@2026!', 'student',   'Computer Science & Engineering', '23CS103', null,         4],
            ['Sneha Iyer',           '23cs104@obe360.edu',     'stu_104',   'Student@2026!', 'student',   'Computer Science & Engineering', '23CS104', null,         4],
            ['Kabir Malhotra',       '23cs105@obe360.edu',     'stu_105',   'Student@2026!', 'student',   'Computer Science & Engineering', '23CS105', null,         4],
        ];

        $userIds = [];
        $uStmt = $pdo->prepare(
            'INSERT INTO users (full_name, email, username, password_hash, role, department, roll_number, employee_id, semester, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
        );
        foreach ($demoUsers as $u) {
            $hash = password_hash($u[3], PASSWORD_BCRYPT);
            $uStmt->execute([$u[0], $u[1], $u[2], $hash, $u[4], $u[5], $u[6], $u[7], $u[8]]);
            $userIds[$u[2]] = (int) $pdo->lastInsertId();
        }
        $counts['users'] = count($demoUsers);

        $hodId      = $userIds['hod_cs'];
        $examCellId = $userIds['exam_cell'];
        $fac1Id     = $userIds['fac_sharma'];
        $fac2Id     = $userIds['fac_nair'];
        $studentIds = [
            '23CS101' => $userIds['stu_101'],
            '23CS102' => $userIds['stu_102'],
            '23CS103' => $userIds['stu_103'],
            '23CS104' => $userIds['stu_104'],
            '23CS105' => $userIds['stu_105'],
        ];

        // --------------------------------------------------------------------
        // 2. Institutional OBE Settings
        // --------------------------------------------------------------------
        $pdo->prepare(
            "INSERT INTO obe_settings
                (setting_scope, default_student_pass_threshold_pct, default_co_target_pct, default_direct_weight_pct, default_indirect_weight_pct, level_3_min_pct, level_2_min_pct, level_1_min_pct, absent_policy, updated_by)
             VALUES ('institutional', 50.00, 60.00, 80.00, 20.00, 70.00, 60.00, 50.00, 'exclude', ?)"
        )->execute([$hodId]);
        $counts['obe_settings'] = 1;

        // --------------------------------------------------------------------
        // 3. Program Outcomes (PO1 - PO12)
        // --------------------------------------------------------------------
        $pos = [
            ['PO1',  'Engineering Knowledge',            'Apply knowledge of mathematics, science, engineering fundamentals, and computing specialization to solve complex engineering problems.', 65.00],
            ['PO2',  'Problem Analysis',                 'Identify, formulate, review research literature, and analyze complex engineering problems reaching substantiated conclusions.', 65.00],
            ['PO3',  'Design / Development of Solutions','Design solutions for complex engineering problems and design system components or processes with societal and environmental awareness.', 60.00],
            ['PO4',  'Conduct Investigations',           'Use research-based knowledge and methods including design of experiments, data analysis, and synthesis to provide valid conclusions.', 60.00],
            ['PO5',  'Modern Tool Usage',                'Create, select, and apply appropriate techniques, resources, and modern engineering and IT tools with an understanding of limitations.', 60.00],
            ['PO6',  'Engineer and Society',             'Apply reasoning informed by contextual knowledge to assess societal, health, safety, legal, and cultural responsibilities.', 55.00],
            ['PO7',  'Environment and Sustainability',   'Understand the impact of professional engineering solutions in societal and environmental contexts and demonstrate sustainable development.', 55.00],
            ['PO8',  'Ethics',                           'Apply ethical principles and commit to professional ethics and responsibilities and norms of engineering practice.', 60.00],
            ['PO9',  'Individual and Team Work',         'Function effectively as an individual and as a member or leader in diverse teams and multidisciplinary settings.', 60.00],
            ['PO10', 'Communication',                    'Communicate effectively on complex engineering activities with the engineering community and society at large.', 60.00],
            ['PO11', 'Project Management & Finance',     'Demonstrate knowledge and understanding of engineering and management principles to manage projects in multidisciplinary environments.', 55.00],
            ['PO12', 'Life-long Learning',               'Recognize the need for, and have the preparation and ability to engage in independent and life-long learning.', 60.00],
        ];
        $poIds = [];
        $poStmt = $pdo->prepare(
            "INSERT INTO program_outcomes (po_code, title, description, category, target_attainment_pct, is_active, created_by)
             VALUES (?, ?, ?, 'PO', ?, 1, ?)"
        );
        foreach ($pos as $p) {
            $poStmt->execute([$p[0], $p[1], $p[2], $p[3], $hodId]);
            $poIds[$p[0]] = (int) $pdo->lastInsertId();
        }
        $counts['program_outcomes'] = count($pos);

        // --------------------------------------------------------------------
        // 4. Three Courses + 5 Units Each + Student Enrollments
        // --------------------------------------------------------------------
        $coursesData = [
            'CS301' => [
                'name'    => 'Data Structures',
                'faculty' => $fac1Id,
                'units'   => [
                    1 => ['Asymptotic Analysis & Arrays',        'Time/space complexity, Big-O notation, sparse matrices, recursion'],
                    2 => ['Stacks, Queues & Linked Lists',       'Circular queues, priority queues, singly/doubly linked lists'],
                    3 => ['Trees & Binary Search Trees',         'Tree traversals, BST operations, AVL rotations, B-Trees'],
                    4 => ['Graphs & Traversal Algorithms',       'BFS, DFS, Dijkstra, MST (Prim/Kruskal), topological sort'],
                    5 => ['Sorting, Searching & Hashing',        'QuickSort, MergeSort, HeapSort, hash collision resolution'],
                ],
                'cos' => [
                    ['CO1', 1, 'Analyze algorithmic time and space complexity using asymptotic notations.', 'L4', 65.00],
                    ['CO2', 2, 'Implement linear data structures including stacks, queues, and linked lists.', 'L3', 65.00],
                    ['CO3', 3, 'Construct and balance hierarchical tree structures such as BST and AVL trees.', 'L3', 60.00],
                    ['CO4', 4, 'Apply graph algorithms for shortest path and minimum spanning tree problems.', 'L4', 60.00],
                    ['CO5', 5, 'Evaluate sorting, searching, and hashing strategies for performance trade-offs.', 'L5', 60.00],
                ],
            ],
            'CS302' => [
                'name'    => 'Database Management Systems',
                'faculty' => $fac2Id,
                'units'   => [
                    1 => ['ER Modeling & Relational Algebra',    'EER diagrams, relational schema mapping, selection/projection/join'],
                    2 => ['SQL Queries & Integrity Constraints', 'DDL, DML, nested subqueries, views, triggers, assertions'],
                    3 => ['Normalization & Functional Dependencies','1NF, 2NF, 3NF, BCNF, lossless join, dependency preservation'],
                    4 => ['Transaction Management & Concurrency','ACID properties, serializability, 2PL, deadlock handling'],
                    5 => ['Indexing, Hashing & Query Optimization','B+ Trees, static/dynamic hashing, cost-based query plans'],
                ],
                'cos' => [
                    ['CO1', 1, 'Design conceptual ER models and translate them into relational schemas.', 'L3', 65.00],
                    ['CO2', 2, 'Formulate complex SQL queries, views, and integrity constraints.', 'L3', 65.00],
                    ['CO3', 3, 'Normalize relational schemas up to BCNF using functional dependencies.', 'L4', 60.00],
                    ['CO4', 4, 'Analyze concurrency control protocols and recovery mechanisms for ACID transactions.', 'L4', 60.00],
                    ['CO5', 5, 'Evaluate indexing structures and query execution plans for database tuning.', 'L5', 60.00],
                ],
            ],
            'CS303' => [
                'name'    => 'Operating Systems',
                'faculty' => $fac1Id,
                'units'   => [
                    1 => ['OS Architecture & Process Management','System calls, process states, PCB, threads, IPC'],
                    2 => ['CPU Scheduling & Synchronization',    'FCFS, SJF, RR, MLFQ, semaphores, monitors, classic problems'],
                    3 => ['Deadlocks & Handling Strategies',     'Resource allocation graphs, Banker algorithm, prevention/recovery'],
                    4 => ['Memory Management & Virtual Memory',  'Paging, segmentation, TLB, page replacement (LRU/FIFO/Optimal)'],
                    5 => ['File Systems & Disk Scheduling',      'Inodes, directory structure, FCFS/SCAN/C-SCAN disk scheduling'],
                ],
                'cos' => [
                    ['CO1', 1, 'Explain operating system architectures, system calls, and process lifecycles.', 'L2', 65.00],
                    ['CO2', 2, 'Apply CPU scheduling algorithms and synchronization primitives to prevent race conditions.', 'L3', 65.00],
                    ['CO3', 3, 'Analyze deadlock conditions and apply Banker algorithm for safe state verification.', 'L4', 60.00],
                    ['CO4', 4, 'Evaluate paging, segmentation, and virtual memory page replacement policies.', 'L5', 60.00],
                    ['CO5', 5, 'Design file allocation and disk scheduling strategies for I/O efficiency.', 'L3', 60.00],
                ],
            ],
        ];

        $courseIds = [];
        $unitIds   = [];
        $coIds     = [];

        $cStmt  = $pdo->prepare(
            "INSERT INTO courses (course_code, course_name, department, semester, credits, academic_year, faculty_id, co_target_pct, student_pass_threshold_pct, direct_weight_pct, indirect_weight_pct, level_3_min_pct, level_2_min_pct, level_1_min_pct, is_active)
             VALUES (?, ?, 'Computer Science & Engineering', 4, 4, '2026-27', ?, 60.00, 50.00, 80.00, 20.00, 70.00, 60.00, 50.00, 1)"
        );
        $unStmt = $pdo->prepare('INSERT INTO course_units (course_id, unit_number, unit_title, description) VALUES (?, ?, ?, ?)');
        $coStmt = $pdo->prepare('INSERT INTO course_outcomes (course_id, unit_id, co_code, description, bloom_level, target_attainment_pct, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)');
        $scStmt = $pdo->prepare("INSERT INTO student_courses (student_id, course_id, academic_year, status) VALUES (?, ?, '2026-27', 'enrolled')");

        foreach ($coursesData as $code => $cInfo) {
            $cStmt->execute([$code, $cInfo['name'], $cInfo['faculty']]);
            $cid = (int) $pdo->lastInsertId();
            $courseIds[$code] = $cid;

            foreach ($cInfo['units'] as $uNum => $uData) {
                $unStmt->execute([$cid, $uNum, $uData[0], $uData[1]]);
                $unitIds[$code][$uNum] = (int) $pdo->lastInsertId();
            }

            foreach ($cInfo['cos'] as $co) {
                $coStmt->execute([$cid, $unitIds[$code][$co[1]], $co[0], $co[2], $co[3], $co[4]]);
                $coIds[$code][$co[0]] = (int) $pdo->lastInsertId();
            }

            foreach ($studentIds as $sid) {
                $scStmt->execute([$sid, $cid]);
            }
        }
        $counts['courses']         = count($courseIds);
        $counts['course_units']    = 15;
        $counts['course_outcomes'] = 15;
        $counts['student_courses'] = 15;

        // --------------------------------------------------------------------
        // 5. CO-PO Mapping Matrix (Realistic correlations 0-3)
        // --------------------------------------------------------------------
        $coPoPatterns = [
            'CO1' => ['PO1' => 3, 'PO2' => 3, 'PO3' => 1, 'PO4' => 1, 'PO12' => 1],
            'CO2' => ['PO1' => 3, 'PO2' => 2, 'PO3' => 3, 'PO5' => 2, 'PO9' => 1],
            'CO3' => ['PO1' => 2, 'PO2' => 3, 'PO3' => 3, 'PO4' => 2, 'PO5' => 2],
            'CO4' => ['PO1' => 2, 'PO2' => 3, 'PO3' => 2, 'PO4' => 3, 'PO12' => 2],
            'CO5' => ['PO1' => 2, 'PO2' => 2, 'PO3' => 3, 'PO4' => 2, 'PO5' => 3, 'PO11' => 1],
        ];
        $copoStmt = $pdo->prepare(
            'INSERT INTO co_po_matrix (co_id, po_id, correlation_level, rationale, updated_by) VALUES (?, ?, ?, ?, ?)'
        );
        $copoCount = 0;
        foreach ($coursesData as $code => $cInfo) {
            foreach ($coIds[$code] as $coCode => $coId) {
                foreach ($poIds as $poCode => $poId) {
                    $level = $coPoPatterns[$coCode][$poCode] ?? 0;
                    if ($level > 0) {
                        $copoStmt->execute([
                            $coId,
                            $poId,
                            $level,
                            "{$code} {$coCode} aligns with {$poCode} at level {$level}",
                            $cInfo['faculty'],
                        ]);
                        $copoCount++;
                    }
                }
            }
        }
        $counts['co_po_matrix'] = $copoCount;

        // --------------------------------------------------------------------
        // 6. Question Bank (54 Realistic Questions: 27 Exam Pool + 27 Practice Pool)
        // --------------------------------------------------------------------
        $questions = [
            // --- CS301 Data Structures (18 questions: 9 exam, 9 practice) ---
            ['CS301', 1, 'CO1', 'mcq', 'exam',     'L2', 'easy',   2.00, 'Which asymptotic notation represents a tight bound on the running time of an algorithm?', 'Big-O (O)', 'Big-Omega (Ω)', 'Big-Theta (Θ)', 'Little-o (o)', 'C', 'Big-Theta bounds both upper and lower growth rates tightly.', null, 'C - Big-Theta (Θ)'],
            ['CS301', 1, 'CO1', 'mcq', 'exam',     'L4', 'medium', 2.00, 'What is the worst-case time complexity of binary search on a sorted array of n elements?', 'O(1)', 'O(log n)', 'O(n)', 'O(n log n)', 'B', 'Each comparison halves the remaining search space.', null, 'B - O(log n)'],
            ['CS301', 2, 'CO2', 'mcq', 'exam',     'L2', 'easy',   2.00, 'Which data structure strictly follows Last-In-First-Out (LIFO) order?', 'Queue', 'Stack', 'Circular Buffer', 'Binary Heap', 'B', 'Push and pop occur at the top of the stack.', null, 'B - Stack'],
            ['CS301', 2, 'CO2', 'mcq', 'exam',     'L3', 'medium', 2.00, 'In a circular array queue of capacity N using one empty slot convention, when is the queue full?', '(rear + 1) % N == front', 'rear == front', 'rear == N - 1', 'front == -1', 'A', 'Advancing rear wraps around to meet front when one slot separates full from empty.', null, 'A - (rear + 1) % N == front'],
            ['CS301', 3, 'CO3', 'mcq', 'exam',     'L3', 'medium', 2.00, 'Which traversal of a Binary Search Tree yields keys in ascending sorted order?', 'Preorder', 'Inorder', 'Postorder', 'Level-order', 'B', 'Inorder visits Left, Root, Right.', null, 'B - Inorder'],
            ['CS301', 4, 'CO4', 'mcq', 'exam',     'L3', 'medium', 2.00, 'Which data structure is primarily used to implement Breadth-First Search (BFS) on a graph?', 'Stack', 'Queue', 'Priority Queue', 'Disjoint Set', 'B', 'BFS explores vertices level-by-level using FIFO queue.', null, 'B - Queue'],
            ['CS301', 5, 'CO5', 'mcq', 'exam',     'L4', 'hard',   2.00, 'Which sorting algorithm guarantees O(n log n) time complexity in the worst case without extra O(n) auxiliary array?', 'Merge Sort', 'Quick Sort', 'Heap Sort', 'Insertion Sort', 'C', 'Heap Sort runs in-place in O(n log n) worst-case time.', null, 'C - Heap Sort'],
            ['CS301', 1, 'CO1', 'descriptive', 'exam', 'L4', 'medium', 8.00, 'Analyze the time complexity of recursive Merge Sort using a recurrence relation and the Master Theorem.', null, null, null, null, null, null, 'Write T(n) = 2T(n/2) + cn and match Case 2 of Master Theorem.', 'T(n) = 2T(n/2) + Θ(n), a=2, b=2, log_b(a)=1, Case 2 gives Θ(n log n).'],
            ['CS301', 3, 'CO3', 'descriptive', 'exam', 'L3', 'hard',   8.00, 'Construct an AVL tree by inserting keys 30, 20, 40, 10, 25, 5 in sequence and show every rotation.', null, null, null, null, null, null, 'Track balance factors after each insertion and perform LL rotation at 30.', 'Final AVL root is 20 with left subtree (10->5) and right subtree (30->25,40) after LL rotation.'],
            // Practice pool CS301
            ['CS301', 1, 'CO1', 'mcq', 'practice', 'L1', 'easy',   1.00, 'What is the space complexity of iterative linear search on an array of n integers?', 'O(1)', 'O(log n)', 'O(n)', 'O(n^2)', 'A', 'Only loop index variables of constant size are used.', null, null],
            ['CS301', 2, 'CO2', 'mcq', 'practice', 'L3', 'medium', 2.00, 'What is the postfix form of the infix expression (A + B) * C?', 'AB+C*', 'ABC+*', '+AB*C', 'AB*C+', 'A', 'Parenthesized A+B converts to AB+, then multiplies by C.', null, null],
            ['CS301', 2, 'CO2', 'mcq', 'practice', 'L2', 'easy',   1.00, 'Deleting the first node of a singly linked list with a head pointer takes what time?', 'O(1)', 'O(log n)', 'O(n)', 'O(n^2)', 'A', 'Updating head = head->next is constant time.', null, null],
            ['CS301', 3, 'CO3', 'mcq', 'practice', 'L2', 'medium', 2.00, 'What is the maximum number of nodes in a binary tree of height h (root at height 0)?', '2^h', '2^(h+1) - 1', '2^h - 1', 'h^2', 'B', 'Geometric sum 1 + 2 + ... + 2^h equals 2^(h+1) - 1.', null, null],
            ['CS301', 4, 'CO4', 'mcq', 'practice', 'L4', 'medium', 2.00, 'Dijkstra shortest-path algorithm fails to guarantee optimality when the graph contains:', 'Cycles', 'Disconnected components', 'Negative edge weights', 'Self-loops of positive weight', 'C', 'Greedy relaxation assumes path weights never decrease when adding edges.', null, null],
            ['CS301', 5, 'CO5', 'mcq', 'practice', 'L3', 'medium', 2.00, 'Which collision resolution technique stores colliding keys in linked lists per bucket?', 'Linear probing', 'Quadratic probing', 'Separate chaining', 'Double hashing', 'C', 'Separate chaining maintains a linked list/chain at each hash slot.', null, null],
            ['CS301', 4, 'CO4', 'descriptive', 'practice', 'L4', 'medium', 5.00, 'Compare Kruskal and Prim algorithms for finding a Minimum Spanning Tree on dense vs sparse graphs.', null, null, null, null, null, null, 'Step 1: State time complexities with binary heap vs Union-Find. Step 2: Contrast edge sorting vs vertex growing.', null],
            ['CS301', 5, 'CO5', 'descriptive', 'practice', 'L5', 'hard',   5.00, 'Explain why QuickSort worst-case O(n^2) occurs and how randomized pivoting mitigates it.', null, null, null, null, null, null, 'Step 1: Show unbalanced partitions on sorted inputs. Step 2: Explain expected O(n log n) under random pivot.', null],
            ['CS301', 3, 'CO3', 'descriptive', 'practice', 'L3', 'medium', 5.00, 'Trace the deletion of a node with two children from a Binary Search Tree.', null, null, null, null, null, null, 'Step 1: Locate inorder successor or predecessor. Step 2: Copy key and recursively delete the successor.', null],

            // --- CS302 Database Management Systems (18 questions: 9 exam, 9 practice) ---
            ['CS302', 1, 'CO1', 'mcq', 'exam',     'L2', 'easy',   2.00, 'In an ER diagram, what does a double oval represent?', 'Key attribute', 'Derived attribute', 'Multivalued attribute', 'Composite attribute', 'C', 'Double ovals denote attributes that can hold multiple values for one entity.', null, 'C - Multivalued attribute'],
            ['CS302', 2, 'CO2', 'mcq', 'exam',     'L3', 'medium', 2.00, 'Which SQL clause filters grouped rows after aggregation?', 'WHERE', 'HAVING', 'GROUP BY', 'ORDER BY', 'B', 'HAVING filters aggregated groups while WHERE filters individual rows.', null, 'B - HAVING'],
            ['CS302', 3, 'CO3', 'mcq', 'exam',     'L4', 'medium', 2.00, 'A relation in 2NF is in 3NF if it contains no:', 'Partial dependencies', 'Transitive dependencies of non-prime attributes on candidate keys', 'Multivalued dependencies', 'Composite keys', 'B', '3NF eliminates transitive functional dependencies of non-prime attributes.', null, 'B - Transitive dependencies'],
            ['CS302', 3, 'CO3', 'mcq', 'exam',     'L4', 'hard',   2.00, 'Every relation in BCNF is guaranteed to be in:', '3NF only', '4NF', '3NF, 2NF, and 1NF', '5NF', 'C', 'BCNF is strictly stronger than 3NF, 2NF, and 1NF.', null, 'C - 3NF, 2NF, and 1NF'],
            ['CS302', 4, 'CO4', 'mcq', 'exam',     'L2', 'easy',   2.00, 'Which ACID property guarantees that committed transaction effects survive system crashes?', 'Atomicity', 'Consistency', 'Isolation', 'Durability', 'D', 'Durability ensures committed changes persist via logs/stable storage.', null, 'D - Durability'],
            ['CS302', 4, 'CO4', 'mcq', 'exam',     'L4', 'medium', 2.00, 'Which locking protocol guarantees conflict serializability without cascading aborts?', 'Basic 2PL', 'Strict 2PL', 'Timestamp ordering', 'Shared-only locking', 'B', 'Strict 2PL holds all exclusive locks until commit or abort.', null, 'B - Strict 2PL'],
            ['CS302', 5, 'CO5', 'mcq', 'exam',     'L3', 'medium', 2.00, 'In a B+ Tree index, where are all data record pointers stored?', 'Internal nodes only', 'Root node only', 'Leaf nodes only', 'All levels equally', 'C', 'B+ Trees store record pointers exclusively in linked leaf nodes.', null, 'C - Leaf nodes only'],
            ['CS302', 3, 'CO3', 'descriptive', 'exam', 'L4', 'hard',   8.00, 'Given R(A,B,C,D,E) with FDs A->BC, CD->E, B->D, E->A, find all candidate keys and decompose into BCNF.', null, null, null, null, null, null, 'Compute attribute closures A+, B+, CD+, E+ to identify candidate keys.', 'Candidate keys: A, E, CD, BC; check superkeys for each FD and decompose cleanly.'],
            ['CS302', 4, 'CO4', 'descriptive', 'exam', 'L4', 'medium', 8.00, 'Explain conflict serializability with a precedence graph and give an example of a non-serializable schedule.', null, null, null, null, null, null, 'Define conflicting operations (R-W, W-R, W-W) and cycle detection in precedence graph.', 'Cycle in precedence graph implies schedule is not conflict serializable.'],
            // Practice pool CS302
            ['CS302', 1, 'CO1', 'mcq', 'practice', 'L2', 'easy',   1.00, 'A weak entity set in an ER model is identified by:', 'Its own primary key alone', 'A partial key combined with its identifying owner entity key', 'A foreign key to all tables', 'A derived attribute', 'B', 'Weak entities rely on owner entities through identifying relationships.', null, null],
            ['CS302', 2, 'CO2', 'mcq', 'practice', 'L3', 'medium', 2.00, 'Which SQL command removes all rows from a table without logging individual row deletions in most DBMS?', 'DELETE', 'DROP', 'TRUNCATE', 'REMOVE', 'C', 'TRUNCATE deallocates table data pages while preserving table structure.', null, null],
            ['CS302', 2, 'CO2', 'mcq', 'practice', 'L3', 'medium', 2.00, 'Which JOIN returns all rows from the left table and matched rows from the right table?', 'INNER JOIN', 'LEFT OUTER JOIN', 'RIGHT OUTER JOIN', 'CROSS JOIN', 'B', 'LEFT OUTER JOIN retains unmatched left-side tuples with NULLs.', null, null],
            ['CS302', 3, 'CO3', 'mcq', 'practice', 'L4', 'medium', 2.00, 'Decomposition of R into R1 and R2 is lossless-join if R1 ∩ R2 is a superkey of:', 'Neither R1 nor R2', 'At least one of R1 or R2', 'Both R1 and R2', 'An external relation', 'B', 'Heath theorem requires common attributes to functionally determine R1 or R2.', null, null],
            ['CS302', 4, 'CO4', 'mcq', 'practice', 'L2', 'easy',   1.00, 'Dirty read occurs when a transaction reads data written by:', 'A committed transaction', 'An uncommitted concurrent transaction', 'A read-only query', 'A checkpoint process', 'B', 'Reading uncommitted data risks inconsistency if the writer aborts.', null, null],
            ['CS302', 5, 'CO5', 'mcq', 'practice', 'L5', 'hard',   2.00, 'Why are B+ Trees preferred over hash indexes for range queries like WHERE salary BETWEEN 40000 AND 70000?', 'Hash indexes cannot index integers', 'B+ Tree leaf nodes are linked in sorted order', 'Hash indexes require O(n) lookup', 'B+ Trees avoid disk I/O completely', 'B', 'Sequential leaf pointers make range scans efficient in B+ Trees.', null, null],
            ['CS302', 1, 'CO1', 'descriptive', 'practice', 'L3', 'medium', 5.00, 'Explain the steps to convert a many-to-many (M:N) ER relationship into relational tables.', null, null, null, null, null, null, 'Step 1: Create junction table. Step 2: Include primary keys of both entities as composite PK + FKs.', null],
            ['CS302', 2, 'CO2', 'descriptive', 'practice', 'L3', 'medium', 5.00, 'Differentiate between correlated and uncorrelated SQL subqueries with examples.', null, null, null, null, null, null, 'Step 1: Note whether inner query references outer row. Step 2: Compare execution frequency.', null],
            ['CS302', 5, 'CO5', 'descriptive', 'practice', 'L5', 'hard',   5.00, 'Discuss how join ordering and index selection impact cost-based query optimization.', null, null, null, null, null, null, 'Step 1: Explain intermediate result size reduction. Step 2: Compare nested-loop vs hash/merge join.', null],

            // --- CS303 Operating Systems (18 questions: 9 exam, 9 practice) ---
            ['CS303', 1, 'CO1', 'mcq', 'exam',     'L2', 'easy',   2.00, 'Which component of the OS stores register values, program counter, and scheduling state for a process?', 'FAT', 'Process Control Block (PCB)', 'TLB', 'Inode', 'B', 'PCB holds complete context needed for process switching.', null, 'B - PCB'],
            ['CS303', 2, 'CO2', 'mcq', 'exam',     'L3', 'medium', 2.00, 'Which CPU scheduling algorithm can suffer from the convoy effect when a CPU-bound process arrives first?', 'Round Robin', 'FCFS', 'SRTF', 'Multilevel Feedback Queue', 'B', 'Short I/O-bound jobs wait behind one long CPU burst in FCFS.', null, 'B - FCFS'],
            ['CS303', 2, 'CO2', 'mcq', 'exam',     'L3', 'medium', 2.00, 'Which semaphore operation decrements the semaphore value and blocks the process if the result is negative?', 'signal()', 'wait()', 'post()', 'yield()', 'B', 'wait() / P() acquires a resource or blocks when unavailable.', null, 'B - wait()'],
            ['CS303', 3, 'CO3', 'mcq', 'exam',     'L2', 'easy',   2.00, 'Which of the following is NOT one of the four Coffman conditions for deadlock?', 'Mutual exclusion', 'Hold and wait', 'Preemption', 'Circular wait', 'C', 'No preemption (not preemption) is required for deadlock.', null, 'C - Preemption'],
            ['CS303', 3, 'CO3', 'mcq', 'exam',     'L4', 'hard',   2.00, 'In Banker algorithm, a system is in a safe state if:', 'At least one safe execution sequence exists', 'All processes hold maximum resources', 'No process waits for I/O', 'CPU utilization exceeds 90%', 'A', 'Existence of a safe sequence guarantees deadlock avoidance.', null, 'A - Safe sequence exists'],
            ['CS303', 4, 'CO4', 'mcq', 'exam',     'L4', 'medium', 2.00, 'Which page replacement algorithm suffers from Belady anomaly?', 'LRU', 'Optimal', 'FIFO', 'LFU', 'C', 'Increasing frames can increase page faults under FIFO.', null, 'C - FIFO'],
            ['CS303', 5, 'CO5', 'mcq', 'exam',     'L3', 'medium', 2.00, 'Which disk scheduling algorithm moves the arm in one direction servicing requests and jumps back without servicing on return?', 'SCAN', 'C-SCAN', 'SSTF', 'FCFS', 'B', 'C-SCAN provides uniform wait times by servicing in one sweep direction.', null, 'B - C-SCAN'],
            ['CS303', 2, 'CO2', 'descriptive', 'exam', 'L3', 'medium', 8.00, 'Compute average waiting time and turnaround time for processes P1(0,7), P2(2,4), P3(4,1), P4(5,4) using Preemptive SJF (SRTF).', null, null, null, null, null, null, 'Draw Gantt chart at arrival times t=0, 2, 4, 5 and compute completion times.', 'Gantt: P1(0-2), P2(2-4), P3(4-5), P2(5-7), P4(7-11), P1(11-16); Avg WT = 3.0 ms.'],
            ['CS303', 4, 'CO4', 'descriptive', 'exam', 'L5', 'hard',   8.00, 'Calculate page faults for reference string 7,0,1,2,0,3,0,4,2,3,0,3,2 with 3 frames using FIFO and LRU.', null, null, null, null, null, null, 'Simulate 3-frame memory state step-by-step for both FIFO and LRU.', 'FIFO yields 15 page faults (or 12 for 13 refs); LRU yields fewer faults via recency tracking.'],
            // Practice pool CS303
            ['CS303', 1, 'CO1', 'mcq', 'practice', 'L1', 'easy',   1.00, 'A thread shares which of the following with other threads of the same process?', 'Stack', 'Program Counter', 'Registers', 'Code and Heap memory', 'D', 'Threads share address space (code, data, heap) while keeping private stacks/registers.', null, null],
            ['CS303', 2, 'CO2', 'mcq', 'practice', 'L3', 'medium', 2.00, 'Round Robin scheduling approaches FCFS when:', 'Time quantum approaches zero', 'Time quantum becomes very large', 'Context switch time is zero', 'All processes have equal priority', 'B', 'If quantum exceeds max CPU burst, every job finishes in one turn like FCFS.', null, null],
            ['CS303', 3, 'CO3', 'mcq', 'practice', 'L3', 'medium', 2.00, 'Numbering resources and requiring processes to request them in increasing order breaks which deadlock condition?', 'Mutual exclusion', 'Hold and wait', 'No preemption', 'Circular wait', 'D', 'Total ordering prevents cycles in the resource wait graph.', null, null],
            ['CS303', 4, 'CO4', 'mcq', 'practice', 'L3', 'medium', 2.00, 'A Translation Lookaside Buffer (TLB) is used to:', 'Store swapped-out pages on disk', 'Cache recent virtual-to-physical page translations', 'Schedule CPU threads', 'Manage disk free blocks', 'B', 'TLB speeds up address translation in hardware.', null, null],
            ['CS303', 4, 'CO4', 'mcq', 'practice', 'L4', 'medium', 2.00, 'Internal fragmentation occurs predominantly in:', 'Variable partitioning', 'Paging (last page of a process)', 'Pure segmentation', 'Linked allocation', 'B', 'Unused space inside a fixed-size allocated page frame is internal fragmentation.', null, null],
            ['CS303', 5, 'CO5', 'mcq', 'practice', 'L2', 'easy',   1.00, 'Which file allocation method eliminates external fragmentation and supports fast direct access via an index block?', 'Contiguous allocation', 'Linked allocation', 'Indexed allocation', 'Sequential tape', 'C', 'Indexed allocation stores all block pointers in an index block.', null, null],
            ['CS303', 1, 'CO1', 'descriptive', 'practice', 'L2', 'easy',   5.00, 'Differentiate between user-level threads and kernel-level threads with trade-offs.', null, null, null, null, null, null, 'Step 1: Compare scheduling visibility to OS kernel. Step 2: Mention blocking system calls and overhead.', null],
            ['CS303', 3, 'CO3', 'descriptive', 'practice', 'L4', 'medium', 5.00, 'Explain how the Dining Philosophers problem illustrates deadlock and starvation, and give a deadlock-free solution.', null, null, null, null, null, null, 'Step 1: Show circular wait on forks. Step 2: Asymmetric pickup or monitor solution.', null],
            ['CS303', 5, 'CO5', 'descriptive', 'practice', 'L3', 'medium', 5.00, 'Describe the structure of a UNIX inode and how it supports large files via indirect pointers.', null, null, null, null, null, null, 'Step 1: List metadata fields. Step 2: Trace direct, single, double, and triple indirect blocks.', null],
        ];

        $qIdsByCoursePool = [];
        $qStmt = $pdo->prepare(
            'INSERT INTO question_bank
                (course_id, unit_id, primary_co_id, question_type, pool_type, bloom_level, difficulty, marks, question_text, option_a, option_b, option_c, option_d, correct_option, explanation, descriptive_hints, answer_key, content_hash, created_by, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
        );
        $qcmStmt = $pdo->prepare('INSERT INTO question_co_mapping (question_id, co_id, weight_pct) VALUES (?, ?, 100.00)');

        foreach ($questions as $idx => $q) {
            [$cCode, $uNum, $coCode, $qType, $pool, $bloom, $diff, $marks, $text, $a, $b, $c, $d, $corr, $expl, $hints, $ansKey] = $q;
            $cid  = $courseIds[$cCode];
            $uid  = $unitIds[$cCode][$uNum];
            $coId = $coIds[$cCode][$coCode];
            $creator = $coursesData[$cCode]['faculty'];
            $hash = normalize_text_hash($text);

            $qStmt->execute([$cid, $uid, $coId, $qType, $pool, $bloom, $diff, $marks, $text, $a, $b, $c, $d, $corr, $expl, $hints, $ansKey, $hash, $creator]);
            $qid = (int) $pdo->lastInsertId();
            $qcmStmt->execute([$qid, $coId]);
            $qIdsByCoursePool[$cCode][$pool][] = [
                'id'    => $qid,
                'type'  => $qType,
                'marks' => $marks,
                'co_id' => $coId,
                'co'    => $coCode,
                'unit'  => $uNum,
                'bloom' => $bloom,
                'text'  => $text,
            ];
        }
        $counts['question_bank'] = count($questions);

        // --------------------------------------------------------------------
        // 7. Exam Papers (with Versioning, Revisions & Approval History)
        // --------------------------------------------------------------------
        $blueprintCs301 = json_encode([
            'part_a_count' => 5,
            'part_b_count' => 2,
            'unit_targets' => ['1' => 10, '2' => 4, '3' => 10, '4' => 2, '5' => 0],
            'bloom_targets'=> ['L2' => 4, 'L3' => 12, 'L4' => 10],
            'difficulty'   => ['easy' => 4, 'medium' => 14, 'hard' => 8],
        ]);

        // Paper 1 (CS301): Published exam paper v1
        $epStmt = $pdo->prepare(
            'INSERT INTO exam_papers
                (root_paper_id, parent_paper_id, paper_code, course_id, title, exam_date, duration_minutes, total_marks, part_a_count, part_b_count, blueprint_config, instructions, status, version_number, is_latest_version, revision_reason, created_by, approved_by, approved_at, locked_by, locked_at, published_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $epStmt->execute([
            null, null, 'EX-CS301-2026-CIA1-V1', $courseIds['CS301'],
            'CS301 CIA-1 Internal Assessment', '2026-10-15', 90, 26.00, 5, 2,
            $blueprintCs301,
            'Answer all Part A MCQs and both Part B descriptive questions.',
            'published', 1, 1, null,
            $examCellId, $hodId, '2026-10-10 11:00:00', $examCellId, '2026-10-11 09:30:00', '2026-10-11 09:35:00'
        ]);
        $paper1Id = (int) $pdo->lastInsertId();
        $pdo->prepare('UPDATE exam_papers SET root_paper_id = ? WHERE id = ?')->execute([$paper1Id, $paper1Id]);

        // Attach 7 exam questions (5 MCQs + 2 Descriptive = 26 marks) to Paper 1
        $cs301ExamQs = $qIdsByCoursePool['CS301']['exam'];
        $selectedForPaper1 = [
            [$cs301ExamQs[0], 'Part A', 'Q1', 1],
            [$cs301ExamQs[1], 'Part A', 'Q2', 2],
            [$cs301ExamQs[2], 'Part A', 'Q3', 3],
            [$cs301ExamQs[3], 'Part A', 'Q4', 4],
            [$cs301ExamQs[4], 'Part A', 'Q5', 5],
            [$cs301ExamQs[7], 'Part B', 'Q6', 6],
            [$cs301ExamQs[8], 'Part B', 'Q7', 7],
        ];
        $epqStmt = $pdo->prepare(
            'INSERT INTO exam_paper_questions (exam_paper_id, question_id, section_name, question_number, display_order, allocated_marks)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $paper1EpqMap = [];
        foreach ($selectedForPaper1 as $item) {
            [$qObj, $sec, $qNum, $ord] = $item;
            $epqStmt->execute([$paper1Id, $qObj['id'], $sec, $qNum, $ord, $qObj['marks']]);
            $paper1EpqMap[$qNum] = [
                'epq_id' => (int) $pdo->lastInsertId(),
                'q_id'   => $qObj['id'],
                'marks'  => $qObj['marks'],
                'type'   => $qObj['type'],
            ];
        }

        // Paper 2 (CS302): Submitted for HOD Approval
        $epStmt->execute([
            null, null, 'EX-CS302-2026-CIA1-V1', $courseIds['CS302'],
            'CS302 DBMS Mid-Term Examination', '2026-12-10', 90, 26.00, 5, 2,
            json_encode(['part_a_count' => 5, 'part_b_count' => 2]),
            'All questions are compulsory.',
            'submitted', 1, 1, null,
            $examCellId, null, null, null, null, null
        ]);
        $paper2Id = (int) $pdo->lastInsertId();
        $pdo->prepare('UPDATE exam_papers SET root_paper_id = ? WHERE id = ?')->execute([$paper2Id, $paper2Id]);
        $cs302ExamQs = $qIdsByCoursePool['CS302']['exam'];
        foreach ([[0,'Part A','Q1',1],[1,'Part A','Q2',2],[2,'Part A','Q3',3],[4,'Part A','Q4',4],[6,'Part A','Q5',5],[7,'Part B','Q6',6],[8,'Part B','Q7',7]] as $row) {
            $qObj = $cs302ExamQs[$row[0]];
            $epqStmt->execute([$paper2Id, $qObj['id'], $row[1], $row[2], $row[3], $qObj['marks']]);
        }

        // Paper 3 (CS303): Approved and ready to lock
        $epStmt->execute([
            null, null, 'EX-CS303-2026-CIA1-V1', $courseIds['CS303'],
            'CS303 Operating Systems Mid-Term', '2026-12-12', 90, 26.00, 5, 2,
            json_encode(['part_a_count' => 5, 'part_b_count' => 2]),
            'Draw Gantt charts and memory frame tables neatly.',
            'approved', 1, 1, null,
            $examCellId, $hodId, '2026-12-01 14:20:00', null, null, null
        ]);
        $paper3Id = (int) $pdo->lastInsertId();
        $pdo->prepare('UPDATE exam_papers SET root_paper_id = ? WHERE id = ?')->execute([$paper3Id, $paper3Id]);
        $cs303ExamQs = $qIdsByCoursePool['CS303']['exam'];
        foreach ([[0,'Part A','Q1',1],[1,'Part A','Q2',2],[3,'Part A','Q3',3],[5,'Part A','Q4',4],[6,'Part A','Q5',5],[7,'Part B','Q6',6],[8,'Part B','Q7',7]] as $row) {
            $qObj = $cs303ExamQs[$row[0]];
            $epqStmt->execute([$paper3Id, $qObj['id'], $row[1], $row[2], $row[3], $qObj['marks']]);
        }

        // Approval history & immutable revision snapshots
        $paStmt = $pdo->prepare(
            'INSERT INTO paper_approvals (exam_paper_id, version_number, reviewer_id, from_status, to_status, action, reason_code, comments)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $paStmt->execute([$paper1Id, 1, $examCellId, 'draft',     'submitted', 'submitted', null, 'Initial balanced blueprint submitted for HOD review.']);
        $paStmt->execute([$paper1Id, 1, $hodId,      'submitted', 'approved',  'approved',  null, 'CO coverage and Bloom levels verified against syllabus.']);
        $paStmt->execute([$paper1Id, 1, $examCellId, 'approved',  'locked',    'locked',    null, 'Paper locked for printing and distribution.']);
        $paStmt->execute([$paper1Id, 1, $examCellId, 'locked',    'published', 'published', null, 'Examination completed; paper linked for marks upload.']);
        $paStmt->execute([$paper2Id, 1, $examCellId, 'draft',     'submitted', 'submitted', null, 'Submitted DBMS mid-term paper for HOD review.']);
        $paStmt->execute([$paper3Id, 1, $examCellId, 'draft',     'submitted', 'submitted', null, 'Submitted OS mid-term paper for HOD review.']);
        $paStmt->execute([$paper3Id, 1, $hodId,      'submitted', 'approved',  'approved',  null, 'Approved for Exam Cell locking.']);

        $revStmt = $pdo->prepare(
            'INSERT INTO exam_paper_revisions (exam_paper_id, version_number, snapshot_event, reason, paper_metadata_json, questions_snapshot_json, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $revStmt->execute([
            $paper1Id, 1, 'approved', 'HOD approved v1',
            json_encode(['paper_code' => 'EX-CS301-2026-CIA1-V1', 'total_marks' => 26.00]),
            json_encode(array_map(fn($x) => ['q_num' => $x[2], 'q_id' => $x[0]['id'], 'marks' => $x[0]['marks']], $selectedForPaper1)),
            $hodId
        ]);
        $revStmt->execute([
            $paper3Id, 1, 'approved', 'HOD approved v1',
            json_encode(['paper_code' => 'EX-CS303-2026-CIA1-V1', 'total_marks' => 26.00]),
            json_encode(['note' => 'OS Mid-Term v1 approved snapshot']),
            $hodId
        ]);
        $counts['exam_papers'] = 3;

        // --------------------------------------------------------------------
        // 8. Assessment Types, Assessments, Student Statuses, Marks & Rubrics
        // --------------------------------------------------------------------
        $aTypes = [
            ['CIA1',       'Continuous Internal Assessment 1', 'direct',   40.00],
            ['CIA2',       'Continuous Internal Assessment 2', 'direct',   40.00],
            ['ENDSEM',     'End Semester Examination',         'direct',   60.00],
            ['ASSIGNMENT', 'Course Assignment / Lab',          'direct',   20.00],
            ['SURVEY',     'Course Exit Indirect Survey',      'indirect', 100.00],
        ];
        $atIds = [];
        $atStmt = $pdo->prepare('INSERT INTO assessment_types (code, name, category, default_weight_pct) VALUES (?, ?, ?, ?)');
        foreach ($aTypes as $at) {
            $atStmt->execute($at);
            $atIds[$at[0]] = (int) $pdo->lastInsertId();
        }

        $assessStmt = $pdo->prepare(
            'INSERT INTO assessments (course_id, assessment_type_id, exam_paper_id, title, assessment_date, max_marks, weight_in_direct_pct, is_published, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)'
        );
        $assessStmt->execute([$courseIds['CS301'], $atIds['CIA1'], $paper1Id, 'CS301 CIA-1 Exam', '2026-10-15', 26.00, 60.00, $fac1Id]);
        $assess1Id = (int) $pdo->lastInsertId();

        $assessStmt->execute([$courseIds['CS301'], $atIds['ASSIGNMENT'], null, 'CS301 Graph & Sorting Lab', '2026-11-05', 20.00, 40.00, $fac1Id]);
        $assess2Id = (int) $pdo->lastInsertId();

        $pdo->prepare('INSERT INTO assessment_co_mapping (assessment_id, co_id, max_marks_for_co) VALUES (?, ?, ?)')
            ->execute([$assess2Id, $coIds['CS301']['CO4'], 10.00]);
        $pdo->prepare('INSERT INTO assessment_co_mapping (assessment_id, co_id, max_marks_for_co) VALUES (?, ?, ?)')
            ->execute([$assess2Id, $coIds['CS301']['CO5'], 10.00]);

        // Descriptive rubrics for Q6 (8 marks) & Q7 (8 marks) on Paper 1
        $rubStmt = $pdo->prepare('INSERT INTO descriptive_rubrics (exam_paper_question_id, criterion_name, max_marks, display_order, created_by) VALUES (?, ?, ?, ?, ?)');
        $q6EpqId = $paper1EpqMap['Q6']['epq_id'];
        $q7EpqId = $paper1EpqMap['Q7']['epq_id'];
        $rubStmt->execute([$q6EpqId, 'Recurrence Formulation',    2.00, 1, $fac1Id]); $r6_1 = (int) $pdo->lastInsertId();
        $rubStmt->execute([$q6EpqId, 'Master Theorem Derivation', 4.00, 2, $fac1Id]); $r6_2 = (int) $pdo->lastInsertId();
        $rubStmt->execute([$q6EpqId, 'Conclusion & Notation',     2.00, 3, $fac1Id]); $r6_3 = (int) $pdo->lastInsertId();

        $rubStmt->execute([$q7EpqId, 'Insertion Sequence Steps',  3.00, 1, $fac1Id]); $r7_1 = (int) $pdo->lastInsertId();
        $rubStmt->execute([$q7EpqId, 'Balance Factor Checks',     2.00, 2, $fac1Id]); $r7_2 = (int) $pdo->lastInsertId();
        $rubStmt->execute([$q7EpqId, 'AVL Rotation Accuracy',     3.00, 3, $fac1Id]); $r7_3 = (int) $pdo->lastInsertId();

        // Student participation statuses & marks for CS301 CIA-1
        // 23CS101..103 present+evaluated; 23CS104 present (weak in CO3); 23CS105 absent (demonstrates explicit absent status!)
        $statusStmt = $pdo->prepare('INSERT INTO assessment_student_statuses (assessment_id, student_id, attendance_status, status_reason, updated_by) VALUES (?, ?, ?, ?, ?)');
        $sqmStmt    = $pdo->prepare(
            'INSERT INTO student_question_marks (assessment_id, student_id, exam_paper_question_id, question_id, question_number, max_marks, marks_obtained, evaluation_status, evaluation_source, entered_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $drsStmt    = $pdo->prepare('INSERT INTO descriptive_rubric_scores (assessment_id, rubric_id, student_id, marks_awarded, feedback, evaluated_by) VALUES (?, ?, ?, ?, ?, ?)');

        $marksMatrix = [
            '23CS101' => ['status' => 'present', 'reason' => null, 'q' => ['Q1'=>2.0,'Q2'=>2.0,'Q3'=>2.0,'Q4'=>2.0,'Q5'=>2.0,'Q6'=>7.0,'Q7'=>6.5], 'r6'=>[2.0,3.5,1.5], 'r7'=>[2.5,2.0,2.0]],
            '23CS102' => ['status' => 'present', 'reason' => null, 'q' => ['Q1'=>2.0,'Q2'=>2.0,'Q3'=>2.0,'Q4'=>0.0,'Q5'=>2.0,'Q6'=>6.5,'Q7'=>7.0], 'r6'=>[2.0,3.0,1.5], 'r7'=>[3.0,2.0,2.0]],
            '23CS103' => ['status' => 'present', 'reason' => null, 'q' => ['Q1'=>2.0,'Q2'=>0.0,'Q3'=>2.0,'Q4'=>2.0,'Q5'=>0.0,'Q6'=>4.5,'Q7'=>2.5], 'r6'=>[1.5,2.0,1.0], 'r7'=>[1.5,0.5,0.5]],
            '23CS104' => ['status' => 'present', 'reason' => null, 'q' => ['Q1'=>2.0,'Q2'=>2.0,'Q3'=>0.0,'Q4'=>0.0,'Q5'=>0.0,'Q6'=>5.5,'Q7'=>2.0], 'r6'=>[2.0,2.5,1.0], 'r7'=>[1.0,0.5,0.5]],
            '23CS105' => ['status' => 'absent',  'reason' => 'Medical leave documented', 'q' => null],
        ];

        foreach ($marksMatrix as $roll => $info) {
            $sid = $studentIds[$roll];
            $statusStmt->execute([$assess1Id, $sid, $info['status'], $info['reason'], $fac1Id]);

            if ($info['status'] === 'present') {
                foreach ($paper1EpqMap as $qNum => $meta) {
                    $src = in_array($qNum, ['Q6', 'Q7'], true) ? 'rubric' : 'csv';
                    $sqmStmt->execute([
                        $assess1Id, $sid, $meta['epq_id'], $meta['q_id'], $qNum,
                        $meta['marks'], $info['q'][$qNum], 'evaluated', $src, $fac1Id
                    ]);
                }
                $drsStmt->execute([$assess1Id, $r6_1, $sid, $info['r6'][0], 'Clear base case.', $fac1Id]);
                $drsStmt->execute([$assess1Id, $r6_2, $sid, $info['r6'][1], 'Good Master Theorem steps.', $fac1Id]);
                $drsStmt->execute([$assess1Id, $r6_3, $sid, $info['r6'][2], 'Proper asymptotic bound.', $fac1Id]);
                $drsStmt->execute([$assess1Id, $r7_1, $sid, $info['r7'][0], 'Check balance factor after insertion.', $fac1Id]);
                $drsStmt->execute([$assess1Id, $r7_2, $sid, $info['r7'][1], 'Verify BF signs.', $fac1Id]);
                $drsStmt->execute([$assess1Id, $r7_3, $sid, $info['r7'][2], 'Practice LL/LR rotations.', $fac1Id]);
            } else {
                foreach ($paper1EpqMap as $qNum => $meta) {
                    $sqmStmt->execute([
                        $assess1Id, $sid, $meta['epq_id'], $meta['q_id'], $qNum,
                        $meta['marks'], null, 'absent', 'csv', $fac1Id
                    ]);
                }
            }
        }
        $counts['assessments'] = 2;

        // Indirect Attainment for CS301 (survey recorded)
        $indStmt = $pdo->prepare("INSERT INTO indirect_attainment (course_id, co_id, academic_year, survey_responses_count, indirect_attainment_pct, remarks, recorded_by) VALUES (?, ?, '2026-27', 42, ?, 'Course exit survey', ?)");
        $indStmt->execute([$courseIds['CS301'], $coIds['CS301']['CO1'], 78.00, $fac1Id]);
        $indStmt->execute([$courseIds['CS301'], $coIds['CS301']['CO2'], 74.00, $fac1Id]);
        $indStmt->execute([$courseIds['CS301'], $coIds['CS301']['CO3'], 62.00, $fac1Id]);

        // Initial attainment snapshot baseline
        $snapStmt = $pdo->prepare(
            'INSERT INTO attainment_snapshots
                (course_id, assessment_id, snapshot_type, outcome_type, outcome_id, direct_pct, indirect_pct, effective_direct_weight_pct, effective_indirect_weight_pct, final_pct, target_pct, attainment_level, students_present_evaluated, students_attained, students_absent, students_exempted, students_unevaluated, calculated_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $snapStmt->execute([$courseIds['CS301'], $assess1Id, 'assessment', 'CO', $coIds['CS301']['CO1'], 100.00, null, 100.00, 0.00, 100.00, 65.00, 3, 4, 4, 1, 0, 0, $fac1Id]);
        $snapStmt->execute([$courseIds['CS301'], $assess1Id, 'assessment', 'CO', $coIds['CS301']['CO2'],  75.00, null, 100.00, 0.00,  75.00, 65.00, 3, 4, 3, 1, 0, 0, $fac1Id]);
        $snapStmt->execute([$courseIds['CS301'], $assess1Id, 'assessment', 'CO', $coIds['CS301']['CO3'],  50.00, null, 100.00, 0.00,  50.00, 60.00, 1, 4, 2, 1, 0, 0, $fac1Id]);

        // --------------------------------------------------------------------
        // 9. Remedial Actions, Practice Attempts & Notifications
        // --------------------------------------------------------------------
        $remStmt = $pdo->prepare(
            'INSERT INTO remedial_actions (course_id, co_id, student_id, assigned_by, title, description, resource_title, resource_url, baseline_co_pct, deadline, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $remStmt->execute([
            $courseIds['CS301'], $coIds['CS301']['CO3'], $studentIds['23CS103'], $fac1Id,
            'AVL Tree Rotation & BST Practice Worksheet',
            'Complete 6 step-by-step AVL insertion and deletion exercises and submit balance factor tables.',
            'AVL Rotations Visual Guide',
            'https://visualgo.net/en/bst',
            45.00, '2026-12-20', 'in_progress'
        ]);
        $remStmt->execute([
            $courseIds['CS301'], $coIds['CS301']['CO3'], $studentIds['23CS104'], $fac1Id,
            'Tree Traversal & Balanced BST Remediation',
            'Review inorder/preorder reconstruction and solve 5 AVL rotation drills.',
            'MIT OCW Balanced Trees Notes',
            'https://ocw.mit.edu/',
            20.00, '2026-12-20', 'assigned'
        ]);
        $counts['remedial_actions'] = 2;

        // Practice attempt for 23CS103
        $pdo->prepare(
            "INSERT INTO student_practice_attempts
                (student_id, course_id, unit_id, difficulty_filter, question_type_filter, total_questions, mcq_count, mcq_correct, total_marks, scored_marks, score_pct, status, started_at, completed_at)
             VALUES (?, ?, ?, 'all', 'mcq', 2, 2, 1, 3.00, 1.00, 33.33, 'completed', '2026-11-28 16:00:00', '2026-11-28 16:10:00')"
        )->execute([$studentIds['23CS103'], $courseIds['CS301'], $unitIds['CS301'][3]]);
        $attId = (int) $pdo->lastInsertId();
        $cs301PracticeQs = $qIdsByCoursePool['CS301']['practice'];
        $pdo->prepare('INSERT INTO student_practice_responses (attempt_id, question_id, selected_option, is_correct, marks_awarded) VALUES (?, ?, ?, ?, ?)')
            ->execute([$attId, $cs301PracticeQs[0]['id'], 'A', 1, 1.00]);
        $pdo->prepare('INSERT INTO student_practice_responses (attempt_id, question_id, selected_option, is_correct, marks_awarded) VALUES (?, ?, ?, ?, ?)')
            ->execute([$attId, $cs301PracticeQs[3]['id'], 'C', 0, 0.00]);

        // Initial Notifications
        $notifStmt = $pdo->prepare('INSERT INTO notifications (user_id, title, message, category, link_url) VALUES (?, ?, ?, ?, ?)');
        $notifStmt->execute([$hodId, 'Exam Paper Awaiting Review', 'CS302 DBMS Mid-Term Examination (v1) has been submitted for approval.', 'action_required', 'hod/paper_approvals.php']);
        $notifStmt->execute([$fac1Id, 'Weak CO Alert: CS301 CO3', 'CS301 CO3 attainment (50.00%) is below target (60.00%). Remedial plans active.', 'warning', 'faculty/remedial_plan.php']);
        $notifStmt->execute([$studentIds['23CS104'], 'Remedial Task Assigned', 'Dr. Priya Sharma assigned "Tree Traversal & Balanced BST Remediation" for CS301 CO3.', 'action_required', 'student/remedial_tasks.php']);

        // Initial Audit Log Entry
        $pdo->prepare(
            "INSERT INTO audit_logs (user_id, user_role, action, entity_type, entity_id, new_values, ip_address)
             VALUES (?, 'admin', 'SYSTEM_SEED_COMPLETED', 'system', null, ?, '127.0.0.1')"
        )->execute([$userIds['admin'], json_encode($counts)]);

        $pdo->commit();
        return $counts;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
