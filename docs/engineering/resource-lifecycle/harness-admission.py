"""Render admission and recovery for a standalone Harness image build."""
from pathlib import Path

from diagrams import Diagram, Edge, Node

with Diagram(
    'Standalone Harness build | Existing implementation\nDotted arrows: runtime flow',
    filename=str(Path(__file__).with_suffix('')),
    show=False,
    direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'labelloc': 't', 'pad': '0.3', 'ranksep': '0.55'},
    node_attr={'fontname': 'DejaVu Sans', 'shape': 'box', 'fixedsize': 'false',
               'width': '1.5', 'height': '0.6', 'margin': '0.15,0.1'},
    edge_attr={'fontname': 'DejaVu Sans', 'style': 'dotted'},
):
    command = Node('bin/harness-check setup\nRuntimeCommand::docker selects the exact worktree tag', nodeid='command')
    admission = Node('Recovery::change\nRead the private record under lock', nodeid='admission')
    bootstrap = Node('Recovery::canRegister + Installation::writeLocator\nCheck prior state and native resources, then record the locator', nodeid='bootstrap')
    hold = Node('Stop before Docker build\nKeep surviving output and unproven resources', nodeid='hold')
    intent = Node('Recovery::save\nSave allocation, daemon and exact pending tag before Docker', nodeid='intent')
    docker = Node('Selected Docker daemon\nBuild with allocation and one-use build labels', nodeid='docker')
    observe = Node('Recovery::reconcile\nMatch native image identity or pending exact tag and build label', nodeid='observe')
    follow = Node('bin/runtime setup or exact-path bin/down\nContinue or retire the same allocation', nodeid='follow')

    command >> Edge(label='1. Dispatch isolated Harness build') >> admission
    admission >> Edge(label='2a. No record') >> bootstrap
    admission >> Edge(label='2b. Admitted existing record') >> intent
    bootstrap >> Edge(label='Refuse prior app state\nor unproven resources') >> hold
    bootstrap >> Edge(label='2c. Eligible') >> intent
    intent >> Edge(label='3. Start labelled build') >> docker
    docker >> Edge(label='4. Observe exact tag, including after interruption') >> observe
    observe >> Edge(label='5. Matching ownership only') >> follow
